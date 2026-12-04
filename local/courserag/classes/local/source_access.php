<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class source_access {
    public static function get_allowed_sources(\stdClass $course, int $userid): array {
        global $DB;

        if (!course_config::is_enabled((int)$course->id)) {
            return [];
        }

        $coursecontext = \context_course::instance($course->id);
        if (!is_enrolled($coursecontext, $userid, '', true)
                || !has_capability('local/courserag:ask', $coursecontext, $userid)) {
            return [];
        }

        $records = $DB->get_records(
            'local_courserag_source',
            ['courseid' => $course->id],
            'cmid ASC'
        );
        if (!$records) {
            return [];
        }

        $modinfo = get_fast_modinfo($course, $userid);
        $coursemodules = $modinfo->get_cms();
        $excludedcmids = source_control::get_excluded_cmids((int)$course->id);
        $sources = [];
        foreach ($records as $source) {
            $cmid = (int)$source->cmid;
            if (in_array($cmid, $excludedcmids, true) || !isset($coursemodules[$cmid])) {
                continue;
            }

            $cm = $coursemodules[$cmid];
            if ($cm->modname !== $source->modname || !$cm->uservisible) {
                continue;
            }

            $modulecontext = \context_module::instance($cmid);
            $viewcapability = 'mod/' . $cm->modname . ':view';
            $hasviewcapability = $cm->modname === 'label'
                || (get_capability_info($viewcapability)
                    && has_capability($viewcapability, $modulecontext, $userid));
            if (!$hasviewcapability || !source_verifier::matches_current_content($source)) {
                continue;
            }

            $url = $cm->modname === 'label'
                ? (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)
                : (new \moodle_url(
                    '/mod/' . $cm->modname . '/view.php',
                    ['id' => $cmid]
                ))->out(false);
            $sources[$cmid] = [
                'course_id' => (int)$course->id,
                'cmid' => $cmid,
                'source_hash' => $source->sourcehash,
                'role' => $source->role,
                'module_type' => $source->modname,
                'filename' => $source->filename,
                'activity_name' => format_string(
                    $cm->name,
                    true,
                    ['context' => $modulecontext]
                ),
                'url' => $url,
            ];
        }

        return array_values($sources);
    }
}
