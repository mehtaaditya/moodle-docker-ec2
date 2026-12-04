<?php

declare(strict_types=1);

if ($argc !== 5) {
    fwrite(
        STDERR,
        "Usage: php moodle.exporter.php <config.php> <course_id> <pdf_cmid> <subtitles_cmid>\n"
    );
    exit(1);
}

[, $configpath, $courseid, $pdfcmid, $subtitlescmid] = $argv;

if (!is_file($configpath) || !is_readable($configpath)) {
    throw new InvalidArgumentException("The Moodle config.php path is not a readable file.");
}

$ids = [
    'course_id' => $courseid,
    'pdf_cmid' => $pdfcmid,
    'subtitles_cmid' => $subtitlescmid,
];

foreach ($ids as $name => $id) {
    if (!ctype_digit($id) || (int)$id < 1) {
        throw new InvalidArgumentException("{$name} must be a positive integer.");
    }
}

$courseid = (int)$courseid;
$pdfcmid = (int)$pdfcmid;
$subtitlescmid = (int)$subtitlescmid;

if ($pdfcmid === $subtitlescmid) {
    throw new InvalidArgumentException("The PDF and subtitles must use different activities.");
}

define('CLI_SCRIPT', true);
require $configpath;

$course = $DB->get_record('course', ['id' => $courseid], 'id, fullname', MUST_EXIST);
$sources = [];

$pdfcm = get_coursemodule_from_id('', $pdfcmid, $courseid, false, MUST_EXIST);
if ($pdfcm->modname !== 'resource') {
    throw new RuntimeException("PDF cmid {$pdfcmid} must point to a File resource.");
}
if (empty($pdfcm->visible)) {
    throw new RuntimeException("PDF activity {$pdfcmid} is hidden from learners.");
}

$pdfcontext = context_module::instance($pdfcm->id);
$files = get_file_storage()->get_area_files(
    $pdfcontext->id,
    'mod_resource',
    'content',
    0,
    'id',
    false
);

if (count($files) !== 1) {
    throw new RuntimeException(
        "PDF activity {$pdfcmid} contains " . count($files) .
        " files; exactly one file is required."
    );
}

$pdffile = reset($files);
$pdfbytes = $pdffile->get_content();
if (substr($pdfbytes, 0, 5) !== '%PDF-') {
    throw new RuntimeException("The file in PDF activity {$pdfcmid} is not a PDF.");
}

$sources[] = [
    'role' => 'pdf',
    'course_id' => (int)$course->id,
    'course_name' => $course->fullname,
    'cmid' => (int)$pdfcm->id,
    'activity_name' => $pdfcm->name,
    'module_type' => $pdfcm->modname,
    'file_id' => (int)$pdffile->get_id(),
    'filename' => $pdffile->get_filename(),
    'mime_type' => $pdffile->get_mimetype(),
    'encoding' => 'base64',
    'data_b64' => base64_encode($pdfbytes),
];

$subtitlescm = get_coursemodule_from_id('', $subtitlescmid, $courseid, false, MUST_EXIST);
if ($subtitlescm->modname !== 'page') {
    throw new RuntimeException("Subtitles cmid {$subtitlescmid} must point to a Page activity.");
}
if (empty($subtitlescm->visible)) {
    throw new RuntimeException("Subtitles activity {$subtitlescmid} is hidden from learners.");
}

$page = $DB->get_record(
    'page',
    ['id' => $subtitlescm->instance, 'course' => $courseid],
    'id, content, contentformat',
    MUST_EXIST
);

if (trim(strip_tags($page->content)) === '') {
    throw new RuntimeException("The subtitles page {$subtitlescmid} is empty.");
}

$sources[] = [
    'role' => 'subtitles',
    'course_id' => (int)$course->id,
    'course_name' => $course->fullname,
    'cmid' => (int)$subtitlescm->id,
    'activity_name' => $subtitlescm->name,
    'module_type' => $subtitlescm->modname,
    'file_id' => null,
    'filename' => null,
    'mime_type' => 'text/html',
    'content_format' => (int)$page->contentformat,
    'encoding' => 'base64',
    'data_b64' => base64_encode($page->content),
];

echo json_encode(
    $sources,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
), PHP_EOL;
