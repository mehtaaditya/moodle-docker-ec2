<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class material_discovery {
    private const TEXT_MODULES = [
        'assign',
        'choice',
        'feedback',
        'forum',
        'glossary',
        'lesson',
        'quiz',
        'url',
        'workshop',
    ];

    private const EXCLUDED_MODULES = [
        'data',
        'wiki',
    ];

    private const SUPPORTED_EXTENSIONS = [
        'pdf',
        'docx',
        'pptx',
        'txt',
        'md',
        'markdown',
        'html',
        'htm',
        'vtt',
        'srt',
        'mp3',
        'wav',
        'm4a',
        'aac',
        'flac',
        'ogg',
        'mp4',
        'mov',
        'mkv',
        'webm',
    ];

    public static function discover_course(int $courseid, ?int $onlycmid = null): array {
        $course = get_course($courseid);
        $modinfo = get_fast_modinfo($course);
        $sources = [];

        foreach ($modinfo->get_cms() as $cm) {
            if ($onlycmid !== null && (int)$cm->id !== $onlycmid) {
                continue;
            }
            if (empty($cm->visible)) {
                continue;
            }
            $sources[] = self::discover_activity($course, $cm);
        }

        return $sources;
    }

    public static function discover_activity(\stdClass $course, \cm_info $cm): array {
        global $DB;

        $base = [
            'course_id' => (int)$course->id,
            'course_name' => format_string($course->fullname),
            'cmid' => (int)$cm->id,
            'activity_name' => format_string($cm->name),
            'module_type' => $cm->modname,
            'sourcekey' => 'activity',
            'role' => 'document',
            'text' => [],
            'files' => [],
            'source_hash' => '',
            'status' => 'supported',
            'message' => '',
        ];

        if (in_array($cm->modname, self::EXCLUDED_MODULES, true)) {
            $base['status'] = 'excluded';
            $base['message'] = get_string('learnercontentexcluded', 'local_courserag');
            return $base;
        }

        if ($cm->modname === 'resource' || $cm->modname === 'folder') {
            $component = $cm->modname === 'resource' ? 'mod_resource' : 'mod_folder';
            $files = get_file_storage()->get_area_files(
                \context_module::instance($cm->id)->id,
                $component,
                'content',
                0,
                'filepath ASC, filename ASC',
                false
            );
            $base['files'] = array_values($files);
            foreach ($base['files'] as $file) {
                $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
                if (!in_array($extension, self::SUPPORTED_EXTENSIONS, true)) {
                    $base['status'] = 'unsupported';
                    $base['message'] = get_string(
                        'unsupportedfiletype',
                        'local_courserag',
                        $file->get_filename()
                    );
                    return $base;
                }
            }
        } elseif ($cm->modname === 'page') {
            $page = $DB->get_record('page', ['id' => $cm->instance, 'course' => $course->id]);
            if ($page) {
                $base['text'][] = [
                    'name' => $cm->name,
                    'content' => $page->content,
                    'format' => (int)$page->contentformat,
                ];
            }
        } elseif ($cm->modname === 'book') {
            $chapters = $DB->get_records(
                'book_chapters',
                ['bookid' => $cm->instance],
                'pagenum ASC',
                'id, title, content, contentformat'
            );
            foreach ($chapters as $chapter) {
                $base['text'][] = [
                    'name' => $chapter->title,
                    'content' => $chapter->content,
                    'format' => (int)$chapter->contentformat,
                ];
            }
        } elseif ($cm->modname === 'label' || in_array($cm->modname, self::TEXT_MODULES, true)) {
            $module = $DB->get_record(
                $cm->modname,
                ['id' => $cm->instance],
                'id, intro, introformat'
            );
            if ($module && trim((string)$module->intro) !== '') {
                $base['text'][] = [
                    'name' => $cm->name,
                    'content' => $module->intro,
                    'format' => (int)$module->introformat,
                ];
            }
        } else {
            $base['status'] = 'unsupported';
            $base['message'] = get_string(
                'unsupportedactivitytype',
                'local_courserag',
                $cm->modname
            );
            return $base;
        }

        if (!$base['files'] && !$base['text']) {
            $base['status'] = 'unsupported';
            $base['message'] = get_string('noextractablecontent', 'local_courserag');
            return $base;
        }

        $hash = hash_init('sha256');
        hash_update($hash, $cm->modname . ':' . $cm->id . "\n");
        foreach ($base['text'] as $text) {
            hash_update(
                $hash,
                $text['name'] . ':' . hash('sha256', (string)$text['content']) . "\n"
            );
        }
        foreach ($base['files'] as $file) {
            hash_update(
                $hash,
                $file->get_filepath() . $file->get_filename() . ':' .
                $file->get_contenthash() . "\n"
            );
        }
        $base['source_hash'] = hash_final($hash);

        $filenames = array_map(
            static fn($file): string => $file->get_filename(),
            $base['files']
        );
        $base['filename'] = count($filenames) === 1 ? $filenames[0] : '';
        $base['mimetype'] = count($base['files']) === 1
            ? $base['files'][0]->get_mimetype()
            : 'text/html';
        return $base;
    }
}
