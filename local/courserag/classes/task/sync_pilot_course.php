<?php

namespace local_courserag\task;

defined('MOODLE_INTERNAL') || die();

use local_courserag\local\course_config;
use local_courserag\local\index_manager;

class sync_pilot_course extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('syncpilotcoursetask', 'local_courserag');
    }

    public function execute(): void {
        $courseids = course_config::get_selected_course_ids();
        if (!$courseids) {
            index_manager::remove_sources_for_unselected_courses([]);
            debugging('No courses are enabled for Course RAG indexing.', DEBUG_DEVELOPER);
            return;
        }

        foreach ($courseids as $courseid) {
            $runid = index_manager::create_run($courseid, 'scheduled');
            index_manager::execute_run($runid, $courseid);
        }

        index_manager::remove_sources_for_unselected_courses($courseids);
    }
}
