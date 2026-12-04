<?php

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core\hook\output\before_footer_html_generation::class,
        'callback' => [\local_courserag\hook_listener::class, 'add_course_chat_widget'],
    ],
];
