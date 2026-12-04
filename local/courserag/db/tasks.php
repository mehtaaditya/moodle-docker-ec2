<?php

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => \local_courserag\task\sync_pilot_course::class,
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'dayofweek' => '*',
        'month' => '*',
    ],
];
