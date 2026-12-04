<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class rag_service_exception extends \moodle_exception {
    public function __construct() {
        parent::__construct('ragserviceerror', 'local_courserag');
    }
}
