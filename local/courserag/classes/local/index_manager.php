<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class index_manager {
    public static function create_run(
        int $courseid,
        string $trigger,
        int $requestedby = 0
    ): int {
        global $DB;

        $now = time();
        $runid = $DB->insert_record('local_courserag_sync_run', (object)[
            'courseid' => $courseid,
            'requestedby' => $requestedby,
            'runtrigger' => $trigger,
            'status' => 'queued',
            'sourcesseen' => 0,
            'indexed' => 0,
            'unchanged' => 0,
            'unsupported' => 0,
            'excluded' => 0,
            'failed' => 0,
            'chunks' => 0,
            'removed' => 0,
            'summary' => '',
            'timecreated' => $now,
            'timestarted' => 0,
            'timefinished' => 0,
        ]);
        return (int)$runid;
    }

    public static function queue_run(
        int $courseid,
        string $trigger,
        int $requestedby,
        bool $force = false,
        ?int $onlycmid = null
    ): int {
        $runid = self::create_run($courseid, $trigger, $requestedby);
        $task = new \local_courserag\task\index_course_run();
        $task->set_custom_data((object)[
            'runid' => $runid,
            'courseid' => $courseid,
            'force' => $force,
            'onlycmid' => $onlycmid,
        ]);
        try {
            $taskid = \core\task\manager::queue_adhoc_task($task);
            if ($taskid < 1) {
                throw new \RuntimeException('Moodle did not queue the Course RAG task.');
            }
        } catch (\Throwable $exception) {
            self::finish_run(
                $runid,
                'failed',
                [get_string('indexqueueerror', 'local_courserag')]
            );
            throw $exception;
        }
        return $runid;
    }

    public static function execute_run(
        int $runid,
        int $courseid,
        bool $force = false,
        ?int $onlycmid = null
    ): void {
        global $DB;

        $factory = \core\lock\lock_config::get_lock_factory('local_courserag');
        $lock = $factory->get_lock('course-' . $courseid, 0);
        if (!$lock) {
            self::finish_run($runid, 'failed', ['A course indexing run is already active.']);
            return;
        }

        try {
            $run = $DB->get_record('local_courserag_sync_run', ['id' => $runid], '*', MUST_EXIST);
            $interruptedruns = $DB->get_records('local_courserag_sync_run', [
                'courseid' => $courseid,
                'status' => 'running',
            ]);
            foreach ($interruptedruns as $interruptedrun) {
                if ((int)$interruptedrun->id !== $runid) {
                    self::finish_run(
                        (int)$interruptedrun->id,
                        'failed',
                        [get_string('runinterrupted', 'local_courserag')]
                    );
                }
            }
            $run->status = 'running';
            $run->timestarted = time();
            $DB->update_record('local_courserag_sync_run', $run);

            $course = get_course($courseid);
            $sources = material_discovery::discover_course($courseid, $onlycmid);
            $counts = [
                'sourcesseen' => count($sources),
                'indexed' => 0,
                'unchanged' => 0,
                'unsupported' => 0,
                'excluded' => 0,
                'failed' => 0,
                'chunks' => 0,
                'removed' => 0,
            ];
            $seen = [];
            $errors = [];
            $client = new rag_client();
            $excludedcmids = source_control::get_excluded_cmids($courseid);

            foreach ($sources as $source) {
                $cmid = (int)$source['cmid'];
                if ($source['status'] === 'supported'
                        && in_array($cmid, $excludedcmids, true)) {
                    $source['status'] = 'excluded';
                    $source['message'] = get_string('sourceexcludedbysetting', 'local_courserag');
                }
                $seen[$cmid] = true;
                $existing = $DB->get_record('local_courserag_source', [
                    'courseid' => $courseid,
                    'cmid' => $cmid,
                ]) ?: null;
                $itemid = self::create_item($runid, $courseid, $source);

                if ($source['status'] === 'excluded' || $source['status'] === 'unsupported') {
                    if ($existing) {
                        try {
                            $counts['removed'] += $client->delete_source($courseid, $cmid);
                            $DB->delete_records('local_courserag_source', ['id' => $existing->id]);
                        } catch (\Throwable $exception) {
                            debugging(
                                'Could not remove stale Course RAG source ' . $cmid . '.',
                                DEBUG_DEVELOPER
                            );
                            $counts['failed']++;
                            $errors[] = $source['activity_name'] . ': ' . get_string(
                                'ragserviceerror',
                                'local_courserag'
                            );
                            self::update_item($itemid, 'failed', 0, $errors[count($errors) - 1]);
                            continue;
                        }
                    }
                    $counts[$source['status']]++;
                    self::update_item($itemid, $source['status'], 0, $source['message']);
                    continue;
                }

                if ($existing && !$force
                        && $existing->modname === $source['module_type']
                        && hash_equals($existing->sourcehash, $source['source_hash'])) {
                    $counts['unchanged']++;
                    self::update_item($itemid, 'unchanged', 0, '');
                    continue;
                }

                self::update_item($itemid, 'processing', 0, '');
                try {
                    $result = $client->ingest_material($source);
                    if ($result['status'] === 'unsupported') {
                        if ($existing) {
                            $counts['removed'] += $client->delete_source($courseid, $cmid);
                            $DB->delete_records('local_courserag_source', ['id' => $existing->id]);
                        }
                        $counts['unsupported']++;
                        self::update_item(
                            $itemid,
                            'unsupported',
                            0,
                            clean_param((string)($result['message'] ?? ''), PARAM_TEXT)
                        );
                        continue;
                    }

                    $current = material_discovery::discover_activity($course, get_fast_modinfo($course)->get_cm($cmid));
                    if ($current['status'] !== 'supported'
                            || !hash_equals($source['source_hash'], $current['source_hash'])) {
                        $counts['removed'] += $client->delete_source($courseid, $cmid);
                        throw new \RuntimeException('The source changed while it was being indexed.');
                    }

                    self::save_source($source, $existing);
                    $counts['indexed']++;
                    $counts['chunks'] += (int)$result['indexed_chunks'];
                    $counts['removed'] += (int)$result['removed_stale_chunks'];
                    self::update_item($itemid, 'indexed', (int)$result['indexed_chunks'], '');
                } catch (\Throwable $exception) {
                    debugging(
                        'Course RAG indexing failed for activity ' . $cmid . ': ' . $exception->getMessage(),
                        DEBUG_DEVELOPER
                    );
                    $counts['failed']++;
                    $message = $exception instanceof rag_service_exception
                        ? get_string('ragserviceerror', 'local_courserag')
                        : clean_param($exception->getMessage(), PARAM_TEXT);
                    $errors[] = $source['activity_name'] . ': ' . $message;
                    self::update_item($itemid, 'failed', 0, $message);
                }
            }

            $records = $DB->get_records('local_courserag_source', ['courseid' => $courseid]);
            foreach ($records as $record) {
                if ($onlycmid !== null && (int)$record->cmid !== $onlycmid) {
                    continue;
                }
                if (isset($seen[(int)$record->cmid])) {
                    continue;
                }

                try {
                    $counts['removed'] += $client->delete_source($courseid, (int)$record->cmid);
                    $DB->delete_records('local_courserag_source', ['id' => $record->id]);
                    $removedsource = [
                        'cmid' => (int)$record->cmid,
                        'sourcekey' => 'activity',
                        'activity_name' => $record->filename ?: ('Activity ' . $record->cmid),
                        'module_type' => $record->modname,
                        'mimetype' => '',
                        'source_hash' => $record->sourcehash,
                    ];
                    $itemid = self::create_item($runid, $courseid, $removedsource);
                    self::update_item($itemid, 'removed', 0, '');
                } catch (\Throwable $exception) {
                    debugging(
                        'Could not remove stale Course RAG source ' . $record->cmid . '.',
                        DEBUG_DEVELOPER
                    );
                    $counts['failed']++;
                    $errors[] = get_string('ragserviceerror', 'local_courserag');
                }
            }

            $status = 'completed';
            if ($counts['failed'] > 0) {
                $status = $counts['indexed'] === 0 && $counts['unchanged'] === 0 ? 'failed' : 'partial';
            } elseif ($counts['unsupported'] > 0) {
                $status = 'partial';
            }
            self::finish_run($runid, $status, $errors, $counts);
        } catch (\Throwable $exception) {
            debugging('Course RAG run ' . $runid . ' failed: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            self::finish_run(
                $runid,
                'failed',
                [get_string('ragserviceerror', 'local_courserag')]
            );
        } finally {
            $lock->release();
        }
    }

    public static function remove_sources_for_unselected_courses(array $selectedcourseids): void {
        global $DB;

        $client = new rag_client();
        $indexedcourseids = $DB->get_fieldset_sql(
            'SELECT DISTINCT courseid FROM {local_courserag_source}'
        );
        foreach ($indexedcourseids as $indexedcourseid) {
            $courseid = (int)$indexedcourseid;
            if (in_array($courseid, $selectedcourseids, true)) {
                continue;
            }

            $factory = \core\lock\lock_config::get_lock_factory('local_courserag');
            $lock = $factory->get_lock('course-' . $courseid, 0);
            if (!$lock) {
                continue;
            }
            try {
                $sources = $DB->get_records('local_courserag_source', ['courseid' => $courseid]);
                foreach ($sources as $source) {
                    try {
                        $client->delete_source($courseid, (int)$source->cmid);
                        $DB->delete_records('local_courserag_source', ['id' => $source->id]);
                    } catch (\Throwable $exception) {
                        debugging(
                            'Could not remove Course RAG source ' . $source->cmid
                                . ' from unselected course ' . $courseid . ': '
                                . $exception->getMessage(),
                            DEBUG_DEVELOPER
                        );
                    }
                }
            } finally {
                $lock->release();
            }
        }
    }

    private static function create_item(int $runid, int $courseid, array $source): int {
        global $DB;

        $filenames = array_map(
            static fn($file): string => $file->get_filename(),
            $source['files'] ?? []
        );
        $name = $source['activity_name'];
        if ($filenames) {
            $name .= ' - ' . implode(', ', $filenames);
        }
        return (int)$DB->insert_record('local_courserag_sync_item', (object)[
            'runid' => $runid,
            'courseid' => $courseid,
            'cmid' => (int)$source['cmid'],
            'sourcekey' => $source['sourcekey'] ?? 'activity',
            'source_name' => \core_text::substr($name, 0, 255),
            'modname' => $source['module_type'],
            'mimetype' => $source['mimetype'] ?? '',
            'sourcehash' => $source['source_hash'] ?? '',
            'status' => 'queued',
            'chunks' => 0,
            'message' => '',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    private static function update_item(int $itemid, string $status, int $chunks, string $message): void {
        global $DB;

        $item = $DB->get_record('local_courserag_sync_item', ['id' => $itemid], '*', MUST_EXIST);
        $item->status = $status;
        $item->chunks = $chunks;
        $item->message = \core_text::substr($message, 0, 1000);
        $item->timemodified = time();
        $DB->update_record('local_courserag_sync_item', $item);
    }

    private static function save_source(array $source, ?\stdClass $existing): void {
        global $DB;

        $record = (object)[
            'courseid' => (int)$source['course_id'],
            'cmid' => (int)$source['cmid'],
            'role' => $source['role'],
            'modname' => $source['module_type'],
            'filename' => $source['filename'],
            'sourcehash' => $source['source_hash'],
            'timemodified' => time(),
        ];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_courserag_source', $record);
            return;
        }
        $record->timecreated = time();
        $DB->insert_record('local_courserag_source', $record);
    }

    private static function finish_run(
        int $runid,
        string $status,
        array $errors,
        array $counts = []
    ): void {
        global $DB;

        $run = $DB->get_record('local_courserag_sync_run', ['id' => $runid]);
        if (!$run) {
            return;
        }
        foreach ([
            'sourcesseen',
            'indexed',
            'unchanged',
            'unsupported',
            'excluded',
            'failed',
            'chunks',
            'removed',
        ] as $field) {
            if (isset($counts[$field])) {
                $run->{$field} = $counts[$field];
            }
        }
        $run->status = $status;
        $run->summary = \core_text::substr(implode("\n", array_slice($errors, 0, 20)), 0, 4000);
        $run->timefinished = time();
        $DB->update_record('local_courserag_sync_run', $run);
    }
}
