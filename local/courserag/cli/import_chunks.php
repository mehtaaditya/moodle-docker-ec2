<?php

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_courserag\local\source_verifier;
use local_courserag\local\rag_client;

if ($argc !== 2) {
    cli_error('Usage: php import_chunks.php <chunks.jsonl>');
}

$filepath = $argv[1];
if (!is_file($filepath) || !is_readable($filepath)) {
    cli_error("Cannot read chunks file: {$filepath}");
}

$handle = fopen($filepath, 'rb');
if ($handle === false) {
    cli_error("Cannot open chunks file: {$filepath}");
}

$sources = [];
$chunks = [];
try {
    while (($line = fgets($handle)) !== false) {
        if (trim($line) === '') {
            continue;
        }

        $chunk = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($chunk)) {
            throw new RuntimeException('Each JSONL line must contain a chunk object.');
        }
        $chunks[] = $chunk;

        $courseid = filter_var($chunk['course_id'] ?? null, FILTER_VALIDATE_INT);
        $cmid = filter_var($chunk['cmid'] ?? null, FILTER_VALIDATE_INT);
        if ($courseid === false || $courseid < 1 || $cmid === false || $cmid < 1) {
            throw new RuntimeException('Each chunk must have positive course_id and cmid values.');
        }

        $role = $chunk['role'] ?? null;
        $modname = $chunk['module_type'] ?? null;
        $rolemodules = ['pdf' => 'resource', 'subtitles' => 'page'];
        if (!is_string($role) || !isset($rolemodules[$role]) || $rolemodules[$role] !== $modname) {
            throw new RuntimeException('Each chunk must have a supported role and matching module_type.');
        }

        $sourcehash = $chunk['source_hash'] ?? null;
        if (!is_string($sourcehash) || !preg_match('/\A[a-f0-9]{64}\z/', $sourcehash)) {
            throw new RuntimeException('Each chunk must contain a valid source_hash.');
        }

        $filename = $chunk['filename'] ?? '';
        if ($role === 'pdf' && (!is_string($filename) || $filename === '')) {
            throw new RuntimeException('PDF chunks must include a filename.');
        }
        if (!is_string($filename)) {
            $filename = '';
        }

        $key = $courseid . ':' . $cmid;
        $source = (object)[
            'courseid' => $courseid,
            'cmid' => $cmid,
            'role' => $role,
            'modname' => $modname,
            'filename' => $filename,
            'sourcehash' => $sourcehash,
        ];

        if (isset($sources[$key]) && (array)$sources[$key] !== (array)$source) {
            throw new RuntimeException("Chunks for course {$courseid}, cmid {$cmid} disagree on source metadata.");
        }
        $sources[$key] = $source;
    }
} finally {
    fclose($handle);
}

if (!$sources) {
    cli_error('No valid source chunks were found.');
}

foreach ($sources as $source) {
    if (!source_verifier::matches_current_content($source)) {
        cli_error(
            "Source course {$source->courseid}, cmid {$source->cmid} no longer matches Moodle. " .
            'Regenerate the chunks before importing.'
        );
    }
}

(new rag_client())->ingest($chunks);

$transaction = $DB->start_delegated_transaction();
$courses = [];
foreach ($sources as $source) {
    $courseid = (int)$source->courseid;
    $cmid = (int)$source->cmid;
    $courses[$courseid][$cmid] = true;

    $existing = $DB->get_record(
        'local_courserag_source',
        ['courseid' => $courseid, 'cmid' => $cmid]
    );
    $record = (object)[
        'courseid' => $courseid,
        'cmid' => $cmid,
        'role' => $source->role,
        'modname' => $source->modname,
        'filename' => $source->filename,
        'sourcehash' => $source->sourcehash,
        'timemodified' => time(),
    ];

    if ($existing) {
        $record->id = $existing->id;
        $DB->update_record('local_courserag_source', $record);
    } else {
        $record->timecreated = time();
        $DB->insert_record('local_courserag_source', $record);
    }
}

foreach ($courses as $courseid => $coursecmids) {
    $existingrecords = $DB->get_records('local_courserag_source', ['courseid' => $courseid]);
    foreach ($existingrecords as $existing) {
        if (!isset($coursecmids[$existing->cmid])) {
            $DB->delete_records('local_courserag_source', ['id' => $existing->id]);
        }
    }
}

$transaction->allow_commit();
cli_writeln('Registered ' . count($sources) . ' source activities from ' . $filepath);
