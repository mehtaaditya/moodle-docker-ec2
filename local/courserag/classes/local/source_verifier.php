<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class source_verifier {
    public static function matches_current_content(\stdClass $source): bool {
        global $DB;

        $cm = get_coursemodule_from_id(
            '',
            (int)$source->cmid,
            (int)$source->courseid,
            false
        );
        if (!$cm || empty($cm->visible) || $cm->modname !== $source->modname) {
            return false;
        }

        if ($source->role === 'document') {
            $course = get_course((int)$source->courseid);
            $modinfo = get_fast_modinfo($course);
            $cminfo = $modinfo->get_cm((int)$source->cmid);
            $current = material_discovery::discover_activity($course, $cminfo);
            return $current['status'] === 'supported'
                && hash_equals($source->sourcehash, $current['source_hash']);
        }

        if ($source->role === 'pdf' && $source->modname === 'resource') {
            $context = \context_module::instance($cm->id);
            $files = get_file_storage()->get_area_files(
                $context->id,
                'mod_resource',
                'content',
                0,
                'id',
                false
            );
            if (count($files) !== 1) {
                return false;
            }

            $file = reset($files);
            if ($file->get_filename() !== $source->filename) {
                return false;
            }

            $handle = $file->get_content_file_handle();
            if (!is_resource($handle)) {
                return false;
            }
            try {
                $hashcontext = hash_init('sha256');
                if (hash_update_stream($hashcontext, $handle) === false) {
                    return false;
                }
                $currenthash = hash_final($hashcontext);
            } finally {
                fclose($handle);
            }
            return hash_equals($source->sourcehash, $currenthash);
        }

        if ($source->role === 'subtitles' && $source->modname === 'page') {
            $page = $DB->get_record(
                'page',
                ['id' => $cm->instance, 'course' => $cm->course],
                'id, content'
            );
            if (!$page) {
                return false;
            }

            $currenthash = hash('sha256', $page->content);
            return hash_equals($source->sourcehash, $currenthash);
        }

        return false;
    }
}
