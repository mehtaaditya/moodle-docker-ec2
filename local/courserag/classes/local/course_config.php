<?php
namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class course_config {
    public static function get_selected_course_ids(): array {
        global $DB;

        $configured = get_config('local_courserag', 'courseids');
        if (is_array($configured)) {
            $values = $configured;
        } else if ($configured === false || $configured === null) {
            $legacysetting = get_config('local_courserag', 'pilotcourseid');
            $legacycourseid = $legacysetting === false || $legacysetting === null
                ? 2
                : (int)$legacysetting;
            $values = $legacycourseid > 1 ? [$legacycourseid] : [];
        } else if (trim((string)$configured) === '') {
            $values = [];
        } else {
            $values = preg_split('/[\s,]+/', trim((string)$configured)) ?: [];
        }

        $courseids = [];
        foreach ($values as $value) {
            $courseid = (int)$value;
            if ($courseid > 1 && $DB->record_exists('course', ['id' => $courseid])) {
                $courseids[$courseid] = $courseid;
            }
        }
        sort($courseids, SORT_NUMERIC);
        return array_values($courseids);
    }

    public static function is_enabled(int $courseid): bool {
        return in_array($courseid, self::get_selected_course_ids(), true);
    }
}
