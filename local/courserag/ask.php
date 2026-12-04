<?php

require(__DIR__ . '/../../config.php');

use local_courserag\local\rag_client;
use local_courserag\local\rag_service_exception;
use local_courserag\local\source_access;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function local_courserag_json_response(int $status, array $response): void {
    http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    local_courserag_json_response(405, ['error' => get_string('chaterror', 'local_courserag')]);
}

$courseid = required_param('id', PARAM_INT);
$question = trim(required_param('question', PARAM_TEXT));
$course = get_course($courseid);
$coursecontext = context_course::instance($course->id);

if (!isloggedin() || isguestuser()) {
    local_courserag_json_response(401, ['error' => get_string('chaterror', 'local_courserag')]);
}
require_login($course);
if (!confirm_sesskey()) {
    local_courserag_json_response(403, ['error' => get_string('chaterror', 'local_courserag')]);
}
if (!is_enrolled($coursecontext, $USER, '', true)
        || !has_capability('local/courserag:ask', $coursecontext)) {
    local_courserag_json_response(403, ['error' => get_string('notenrolled', 'local_courserag')]);
}
if ($question === '' || core_text::strlen($question) > 2000) {
    local_courserag_json_response(400, ['error' => get_string('chaterror', 'local_courserag')]);
}

$sources = source_access::get_allowed_sources($course, (int)$USER->id);
if (!$sources) {
    local_courserag_json_response(200, [
        'answer' => get_string('nosources', 'local_courserag'),
        'sources' => [],
    ]);
}

try {
    $result = (new rag_client())->ask($course->id, $question, $sources);
} catch (rag_service_exception $exception) {
    debugging('Course RAG request failed for course ' . $course->id . '.', DEBUG_DEVELOPER);
    local_courserag_json_response(503, [
        'error' => get_string('ragserviceerror', 'local_courserag'),
    ]);
}

$currentSources = source_access::get_allowed_sources($course, (int)$USER->id);
$currentHashes = [];
foreach ($currentSources as $source) {
    $currentHashes[$source['cmid']] = $source['source_hash'];
}
foreach ($sources as $source) {
    if (!isset($currentHashes[$source['cmid']])
            || !hash_equals($source['source_hash'], $currentHashes[$source['cmid']])) {
        local_courserag_json_response(409, [
            'error' => get_string('sourceschanged', 'local_courserag'),
        ]);
    }
}

if (!isset($result['answer']) || !is_string($result['answer']) || !is_array($result['sources'] ?? null)) {
    local_courserag_json_response(503, [
        'error' => get_string('ragserviceerror', 'local_courserag'),
    ]);
}

$allowedbycmid = [];
foreach ($sources as $source) {
    $allowedbycmid[$source['cmid']] = $source;
}
$citations = [];
foreach ($result['sources'] as $citation) {
    if (!is_array($citation)
            || !isset($citation['cmid'], $citation['reference'])
            || !is_numeric($citation['cmid'])
            || !preg_match('/\AS[1-9][0-9]*\z/', (string)$citation['reference'])) {
        continue;
    }

    $cmid = (int)$citation['cmid'];
    if (!isset($allowedbycmid[$cmid])
            || !isset($citation['source_hash'])
            || !is_string($citation['source_hash'])
            || !hash_equals($allowedbycmid[$cmid]['source_hash'], $citation['source_hash'])) {
        continue;
    }
    $source = $allowedbycmid[$cmid];
    $url = new moodle_url($source['url']);
    $location = '';
    if (isset($citation['page']) && is_numeric($citation['page'])) {
        $page = (int)$citation['page'];
        if (($citation['location_type'] ?? '') === 'slide') {
            $location = get_string('slide', 'local_courserag', $page);
        } elseif ($source['role'] === 'pdf') {
            $url->set_anchor('page=' . $page);
            $location = get_string('pdfpage', 'local_courserag', $page);
        } else {
            $location = get_string('documentpage', 'local_courserag', $page);
        }
    } elseif (isset($citation['cue']) && is_numeric($citation['cue'])) {
        $location = get_string('subtitlecue', 'local_courserag', [
            'cue' => (int)$citation['cue'],
            'start' => (string)($citation['start'] ?? ''),
            'end' => (string)($citation['end'] ?? ''),
        ]);
    }

    $citations[] = [
        'reference' => $citation['reference'],
        'label' => $source['activity_name']
            . (empty($citation['filename']) ? '' : ' - ' . $citation['filename'])
            . ($location === '' ? '' : ' - ' . $location),
        'url' => $url->out(false),
    ];
}

local_courserag_json_response(200, [
    'answer' => $result['answer'],
    'sources' => $citations,
]);
