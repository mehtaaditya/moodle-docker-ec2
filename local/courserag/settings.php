<?php

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_courserag',
        get_string('pluginname', 'local_courserag')
    );
    $ADMIN->add('localplugins', $settings);

    $courseoptions = [];
    foreach (get_courses('all', 'c.fullname ASC', 'c.id,c.fullname') as $course) {
        if ((int)$course->id > 1) {
            $courseoptions[(int)$course->id] = format_string($course->fullname)
                . ' (ID ' . (int)$course->id . ')';
        }
    }

    $settings->add(new admin_setting_configmultiselect(
        'local_courserag/courseids',
        get_string('courseids', 'local_courserag'),
        get_string('courseidsdesc', 'local_courserag'),
        \local_courserag\local\course_config::get_selected_course_ids(),
        $courseoptions
    ));

}
