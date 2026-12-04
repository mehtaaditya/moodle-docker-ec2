<?php

namespace local_courserag\task;

defined('MOODLE_INTERNAL') || die();

use local_courserag\local\index_manager;

class index_course_run extends \core\task\adhoc_task {
    public function get_name(): string {
        return get_string('indexadhocname', 'local_courserag');
    }

    public function execute(): void {
        $data = $this->get_custom_data();
        if (!isset($data->runid, $data->courseid)) {
            throw new \coding_exception('Missing Course RAG run data.');
        }
        index_manager::execute_run(
            (int)$data->runid,
            (int)$data->courseid,
            !empty($data->force),
            empty($data->onlycmid) ? null : (int)$data->onlycmid
        );
    }
}
