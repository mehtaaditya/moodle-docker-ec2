<?php

use local_courserag\local\index_manager;
use local_courserag\local\course_config;
use local_courserag\local\material_discovery;
use local_courserag\local\source_control;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$coursecontext = context_course::instance($course->id);
require_capability('local/courserag:manageindex', $coursecontext);

if (!course_config::is_enabled($courseid)) {
    throw new moodle_exception('indexnotenabledcourse', 'local_courserag');
}

$PAGE->set_url(new moodle_url('/local/courserag/dashboard.php', ['id' => $courseid]));
$PAGE->set_course($course);
$PAGE->set_context($coursecontext);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('indexdashboardheading', 'local_courserag'));
$PAGE->set_heading(format_string($course->fullname));

if (data_submitted()) {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    if ($action === 'run') {
        index_manager::queue_run($courseid, 'manual', (int)$USER->id);
    } elseif ($action === 'retry') {
        $cmid = required_param('cmid', PARAM_INT);
        index_manager::queue_run($courseid, 'retry', (int)$USER->id, true, $cmid);
    } elseif ($action === 'sourcecontrol') {
        $cmid = required_param('cmid', PARAM_INT);
        $enabled = required_param('enabled', PARAM_BOOL);
        $coursemodules = get_fast_modinfo($course)->get_cms();
        if (!isset($coursemodules[$cmid]) || !$coursemodules[$cmid]->visible) {
            throw new moodle_exception('sourcecannotbecontrolled', 'local_courserag');
        }
        $source = material_discovery::discover_activity($course, $coursemodules[$cmid]);
        if ($source['status'] !== 'supported') {
            throw new moodle_exception('sourcecannotbecontrolled', 'local_courserag');
        }
        source_control::set_enabled($courseid, $cmid, $enabled);
        index_manager::queue_run($courseid, 'sourcecontrol', (int)$USER->id, true, $cmid);
    } else {
        throw new moodle_exception('invalidparameter');
    }
    redirect(
        $PAGE->url,
        get_string('indexqueued', 'local_courserag'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('indexdashboardheading', 'local_courserag'));
echo $OUTPUT->notification(
    get_string('indexdashboardintro', 'local_courserag'),
    \core\output\notification::NOTIFY_INFO
);

$discovered = material_discovery::discover_course($courseid);
$sourcecontrols = new html_table();
$sourcecontrols->data = [];
$sourcecontrols->head = [
    get_string('indexsource', 'local_courserag'),
    get_string('indexformat', 'local_courserag'),
    get_string('sourcecontrolstatus', 'local_courserag'),
    '',
];
foreach ($discovered as $source) {
    $enabled = source_control::is_enabled($courseid, (int)$source['cmid']);
    $actionform = '';
    if ($source['status'] === 'supported') {
        $actionform = html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $PAGE->url->out(false),
        ]);
        foreach ([
            'sesskey' => sesskey(),
            'id' => $courseid,
            'action' => 'sourcecontrol',
            'cmid' => (int)$source['cmid'],
            'enabled' => $enabled ? 0 : 1,
        ] as $name => $value) {
            $actionform .= html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => $name,
                'value' => $value,
            ]);
        }
        $actionform .= html_writer::tag(
            'button',
            s(get_string($enabled ? 'sourceexclude' : 'sourceinclude', 'local_courserag')),
            ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']
        );
        $actionform .= html_writer::end_tag('form');
    }

    $sourcecontrols->data[] = [
        s($source['activity_name']),
        s($source['module_type']),
        $source['status'] === 'supported'
            ? get_string($enabled ? 'sourceincluded' : 'sourceexcluded', 'local_courserag')
            : get_string($source['status'], 'local_courserag'),
        $actionform,
    ];
}
echo $OUTPUT->heading(get_string('sourcecontrolheading', 'local_courserag'), 3);
if ($sourcecontrols->data) {
    echo html_writer::table($sourcecontrols);
} else {
    echo $OUTPUT->notification(
        get_string('noindexitems', 'local_courserag'),
        \core\output\notification::NOTIFY_INFO
    );
}

$runform = \html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url->out(false),
    'class' => 'mb-3',
]);
$runform .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$runform .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $courseid]);
$runform .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'run']);
$runform .= \html_writer::tag(
    'button',
    s(get_string('indexrun', 'local_courserag')),
    ['type' => 'submit', 'class' => 'btn btn-primary']
);
$runform .= \html_writer::end_tag('form');
echo $runform;

$runs = $DB->get_records(
    'local_courserag_sync_run',
    ['courseid' => $courseid],
    'timecreated DESC',
    '*',
    0,
    30
);
echo $OUTPUT->heading(get_string('indexrunhistory', 'local_courserag'), 3);
if (!$runs) {
    echo $OUTPUT->notification(
        get_string('noindexruns', 'local_courserag'),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $history = new html_table();
    $history->head = [
        get_string('indexstarted', 'local_courserag'),
        get_string('indexfinished', 'local_courserag'),
        get_string('indexstatus', 'local_courserag'),
        get_string('indexsummary', 'local_courserag'),
        get_string('indexresults', 'local_courserag'),
    ];
    foreach ($runs as $run) {
        $history->data[] = [
            $run->timestarted ? userdate($run->timestarted) : userdate($run->timecreated),
            $run->timefinished ? userdate($run->timefinished) : '-',
            get_string($run->status, 'local_courserag'),
            s($run->summary ?: get_string($run->runtrigger, 'local_courserag')),
            get_string('indexresultscount', 'local_courserag', (object)[
                'sourcesseen' => (int)$run->sourcesseen,
                'indexed' => (int)$run->indexed,
                'unchanged' => (int)$run->unchanged,
                'excluded' => (int)$run->excluded,
                'unsupported' => (int)$run->unsupported,
                'failed' => (int)$run->failed,
                'chunks' => (int)$run->chunks,
                'removed' => (int)$run->removed,
            ]),
        ];
    }
    echo html_writer::table($history);
}

$latest = $runs ? reset($runs) : null;
echo $OUTPUT->heading(get_string('indexsources', 'local_courserag'), 3);
if (!$latest) {
    echo $OUTPUT->notification(
        get_string('noindexruns', 'local_courserag'),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $items = $DB->get_records(
        'local_courserag_sync_item',
        ['runid' => $latest->id],
        'source_name ASC'
    );
    if (!$items) {
        echo $OUTPUT->notification(
            get_string('noindexitems', 'local_courserag'),
            \core\output\notification::NOTIFY_INFO
        );
    } else {
        $sources = new html_table();
        $sources->head = [
            get_string('indexsource', 'local_courserag'),
            get_string('indexformat', 'local_courserag'),
            get_string('indexstatus', 'local_courserag'),
            get_string('indexchunks', 'local_courserag'),
            get_string('indexmessage', 'local_courserag'),
            '',
        ];
        foreach ($items as $item) {
            $retry = '';
            if ($item->status === 'failed') {
                $retryform = \html_writer::start_tag('form', [
                    'method' => 'post',
                    'action' => $PAGE->url->out(false),
                ]);
                $retryform .= \html_writer::empty_tag(
                    'input',
                    ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]
                );
                $retryform .= \html_writer::empty_tag(
                    'input',
                    ['type' => 'hidden', 'name' => 'id', 'value' => $courseid]
                );
                $retryform .= \html_writer::empty_tag(
                    'input',
                    ['type' => 'hidden', 'name' => 'action', 'value' => 'retry']
                );
                $retryform .= \html_writer::empty_tag(
                    'input',
                    ['type' => 'hidden', 'name' => 'cmid', 'value' => $item->cmid]
                );
                $retryform .= \html_writer::tag(
                    'button',
                    s(get_string('runretry', 'local_courserag')),
                    ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']
                );
                $retryform .= \html_writer::end_tag('form');
                $retry = $retryform;
            }
            $sources->data[] = [
                s($item->source_name),
                s($item->mimetype ?: $item->modname),
                get_string($item->status, 'local_courserag'),
                (int)$item->chunks,
                s($item->message),
                $retry,
            ];
        }
        echo html_writer::table($sources);
    }
}

echo $OUTPUT->footer();
