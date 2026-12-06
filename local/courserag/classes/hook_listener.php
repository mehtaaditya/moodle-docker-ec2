<?php

namespace local_courserag;

use core\hook\output\before_footer_html_generation;
use local_courserag\local\source_access;

defined('MOODLE_INTERNAL') || die();

class hook_listener {
    public static function add_course_chat_widget(before_footer_html_generation $hook): void {
        global $USER;

        $page = $hook->renderer->get_page();
        $path = $page->url->get_path();
        $iscoursepage = $path === '/course/view.php';
        $isactivitypage = preg_match('~^/mod/[^/]+/view\.php$~', $path) === 1;
        if ((!$iscoursepage && !$isactivitypage)
                || !isset($page->course->id)
                || !isloggedin()
                || isguestuser()) {
            return;
        }

        $course = $page->course;
        $userid = (int)$USER->id;
        $sources = source_access::get_allowed_sources($course, $userid);
        if (!$sources) {
            return;
        }

        $pluginversion = get_config('local_courserag', 'version');
        $page->requires->js(new \moodle_url('/local/courserag/chat.js', ['v' => $pluginversion]));
        $hook->add_html(self::render_chat_widget($course, $sources, $userid));
    }

    private static function render_chat_widget(\stdClass $course, array $sources, int $userid): string {
        $sourceitems = [];
        foreach ($sources as $source) {
            $sourceitems[] = \html_writer::tag(
                'li',
                \html_writer::link($source['url'], s($source['activity_name']))
            );
        }

        $sourcelist = \html_writer::tag(
            'details',
            \html_writer::tag('summary', s(get_string('availablesources', 'local_courserag')))
                . \html_writer::tag('ul', implode('', $sourceitems)),
            ['class' => 'courserag-available-sources']
        );

        $chat = \html_writer::start_tag('section', [
            'id' => 'courserag-chat',
            'class' => 'courserag-chat',
            'aria-label' => get_string('chatheading', 'local_courserag'),
            'data-course-id' => (int)$course->id,
            'data-user-id' => $userid,
            'data-user-label' => get_string('you', 'local_courserag'),
            'data-assistant-label' => get_string('assistant', 'local_courserag'),
            'data-sources-label' => get_string('sourceslabel', 'local_courserag'),
            'data-sending' => get_string('sending', 'local_courserag'),
            'data-error' => get_string('chaterror', 'local_courserag'),
            'data-history-warning' => get_string('historywarning', 'local_courserag'),
            'data-stylesheet-url' => (new \moodle_url(
                '/local/courserag/styles.css',
                ['v' => get_config('local_courserag', 'version')]
            ))->out(false),
        ]);
        $chat .= \html_writer::tag(
            'p',
            s(get_string('chatintro', 'local_courserag')),
            ['class' => 'courserag-widget-intro']
        );
        $chat .= \html_writer::tag(
            'div',
            \html_writer::tag(
                'p',
                s(get_string('welcome', 'local_courserag')),
                ['class' => 'courserag-welcome']
            ),
            ['id' => 'courserag-messages', 'class' => 'courserag-messages', 'aria-live' => 'polite']
        );
        $chat .= \html_writer::start_tag('form', [
            'id' => 'courserag-chat-form',
            'method' => 'post',
            'action' => (new \moodle_url('/local/courserag/ask.php'))->out(false),
        ]);
        $chat .= \html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'id',
            'value' => $course->id,
        ]);
        $chat .= \html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'sesskey',
            'value' => sesskey(),
        ]);
        $chat .= \html_writer::tag(
            'label',
            s(get_string('questionlabel', 'local_courserag')),
            ['for' => 'courserag-question']
        );
        $chat .= \html_writer::tag('textarea', '', [
            'id' => 'courserag-question',
            'name' => 'question',
            'rows' => 3,
            'maxlength' => 2000,
            'required' => 'required',
            'aria-describedby' => 'courserag-question-hint',
            'placeholder' => get_string('questionplaceholder', 'local_courserag'),
            'class' => 'form-control mb-2',
        ]);
        $chat .= \html_writer::start_tag('div', ['class' => 'courserag-composer-footer']);
        $chat .= \html_writer::tag(
            'span',
            s(get_string('questionhint', 'local_courserag')),
            ['id' => 'courserag-question-hint', 'class' => 'courserag-question-hint']
        );
        $chat .= \html_writer::tag(
            'button',
            s(get_string('askbutton', 'local_courserag')),
            ['type' => 'submit', 'class' => 'btn btn-primary', 'id' => 'courserag-submit']
        );
        $chat .= \html_writer::end_tag('div');
        $chat .= \html_writer::tag('span', '', [
            'id' => 'courserag-status',
            'class' => 'courserag-status',
            'role' => 'status',
            'aria-live' => 'polite',
        ]);
        $chat .= \html_writer::end_tag('form');
        $chat .= \html_writer::end_tag('section');

        return \html_writer::start_tag('details', [
            'id' => 'courserag-widget',
            'class' => 'courserag-widget',
        ])
            . \html_writer::tag(
                'summary',
                s(get_string('chatheading', 'local_courserag')),
                ['class' => 'courserag-widget-toggle']
            )
            . \html_writer::tag(
                'div',
                $sourcelist . $chat,
                ['class' => 'courserag-widget-panel']
            )
            . \html_writer::end_tag('details');
    }
}
