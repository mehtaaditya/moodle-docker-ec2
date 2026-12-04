<?php

defined('MOODLE_INTERNAL') || die();

function local_courserag_extend_navigation_course(
    navigation_node $parentnode,
    stdClass $course,
    context_course $context
): void {
    if (!\local_courserag\local\course_config::is_enabled((int)$course->id)
            || !has_capability('local/courserag:manageindex', $context)) {
        return;
    }

    $parentnode->add(
        get_string('indexdashboard', 'local_courserag'),
        new moodle_url('/local/courserag/dashboard.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_courserag_dashboard'
    );
}
