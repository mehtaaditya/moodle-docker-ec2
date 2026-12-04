<?php
namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class source_control {
    public static function get_excluded_cmids(int $courseid): array {
        global $DB;

        return array_map(
            'intval',
            $DB->get_fieldset_select(
                'local_courserag_source_control',
                'cmid',
                'courseid = :courseid',
                ['courseid' => $courseid]
            )
        );
    }

    public static function is_enabled(int $courseid, int $cmid): bool {
        global $DB;

        return !$DB->record_exists('local_courserag_source_control', [
            'courseid' => $courseid,
            'cmid' => $cmid,
        ]);
    }

    public static function set_enabled(int $courseid, int $cmid, bool $enabled): void {
        global $DB;

        $conditions = ['courseid' => $courseid, 'cmid' => $cmid];
        if ($enabled) {
            $DB->delete_records('local_courserag_source_control', $conditions);
            return;
        }
        if (!$DB->record_exists('local_courserag_source_control', $conditions)) {
            $DB->insert_record('local_courserag_source_control', (object)[
                'courseid' => $courseid,
                'cmid' => $cmid,
                'timecreated' => time(),
            ]);
        }
    }
}
