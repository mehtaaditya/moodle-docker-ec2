<?php

defined('MOODLE_INTERNAL') || die();

function xmldb_local_courserag_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120403) {
        $run = new xmldb_table('local_courserag_sync_run');
        $run->addField(new xmldb_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE));
        $run->addField(new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('requestedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('runtrigger', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'scheduled'));
        $run->addField(new xmldb_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'queued'));
        $run->addField(new xmldb_field('sourcesseen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('indexed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('unchanged', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('unsupported', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('excluded', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('failed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('chunks', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('removed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('summary', XMLDB_TYPE_TEXT));
        $run->addField(new xmldb_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addField(new xmldb_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $run->addKey(new xmldb_key('primary', XMLDB_KEY_PRIMARY, ['id']));
        $run->addIndex(new xmldb_index('coursecreated', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']));
        $run->addIndex(new xmldb_index('coursestatus', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'status']));
        if (!$dbman->table_exists($run)) {
            $dbman->create_table($run);
        }

        $item = new xmldb_table('local_courserag_sync_item');
        $item->addField(new xmldb_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE));
        $item->addField(new xmldb_field('runid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addField(new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addField(new xmldb_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addField(new xmldb_field('sourcekey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, ''));
        $item->addField(new xmldb_field('source_name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, ''));
        $item->addField(new xmldb_field('modname', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, ''));
        $item->addField(new xmldb_field('mimetype', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, ''));
        $item->addField(new xmldb_field('sourcehash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, ''));
        $item->addField(new xmldb_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'queued'));
        $item->addField(new xmldb_field('chunks', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addField(new xmldb_field('message', XMLDB_TYPE_TEXT));
        $item->addField(new xmldb_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addField(new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'));
        $item->addKey(new xmldb_key('primary', XMLDB_KEY_PRIMARY, ['id']));
        $item->addKey(new xmldb_key('runid', XMLDB_KEY_FOREIGN, ['runid'], 'local_courserag_sync_run', ['id']));
        $item->addIndex(new xmldb_index('coursecm', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'cmid']));
        $item->addIndex(new xmldb_index('runstatus', XMLDB_INDEX_NOTUNIQUE, ['runid', 'status']));
        if (!$dbman->table_exists($item)) {
            $dbman->create_table($item);
        }

        upgrade_plugin_savepoint(true, 2026120403, 'local', 'courserag');
    }

    if ($oldversion < 2026120404) {
        $run = new xmldb_table('local_courserag_sync_run');
        $excluded = new xmldb_field(
            'excluded',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        );
        if ($dbman->table_exists($run) && !$dbman->field_exists($run, $excluded)) {
            $dbman->add_field($run, $excluded);
        }

        upgrade_plugin_savepoint(true, 2026120404, 'local', 'courserag');
    }

    if ($oldversion < 2026120405) {
        $run = new xmldb_table('local_courserag_sync_run');
        $oldtrigger = new xmldb_field(
            'trigger',
            XMLDB_TYPE_CHAR,
            '16',
            null,
            XMLDB_NOTNULL,
            null,
            'scheduled'
        );
        $newtrigger = new xmldb_field('runtrigger');
        if ($dbman->table_exists($run)
                && $dbman->field_exists($run, $oldtrigger)
                && !$dbman->field_exists($run, $newtrigger)) {
            $dbman->rename_field($run, $oldtrigger, 'runtrigger');
        }

        upgrade_plugin_savepoint(true, 2026120405, 'local', 'courserag');
    }

    if ($oldversion < 2026120407) {
        $sourcecontrol = new xmldb_table('local_courserag_source_control');
        $sourcecontrol->addField(new xmldb_field(
            'id',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            XMLDB_SEQUENCE
        ));
        $sourcecontrol->addField(new xmldb_field(
            'courseid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        ));
        $sourcecontrol->addField(new xmldb_field(
            'cmid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        ));
        $sourcecontrol->addField(new xmldb_field(
            'timecreated',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        ));
        $sourcecontrol->addKey(new xmldb_key('primary', XMLDB_KEY_PRIMARY, ['id']));
        $sourcecontrol->addKey(new xmldb_key('coursecm', XMLDB_KEY_UNIQUE, ['courseid', 'cmid']));
        $sourcecontrol->addIndex(new xmldb_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']));
        if (!$dbman->table_exists($sourcecontrol)) {
            $dbman->create_table($sourcecontrol);
        }

        $courseids = get_config('local_courserag', 'courseids');
        if ($courseids === false || trim((string)$courseids) === '') {
            $legacysetting = get_config('local_courserag', 'pilotcourseid');
            $legacycourseid = $legacysetting === false || $legacysetting === null
                ? 2
                : (int)$legacysetting;
            if ($legacycourseid > 1 && $DB->record_exists('course', ['id' => $legacycourseid])) {
                set_config('courseids', (string)$legacycourseid, 'local_courserag');
            }
        }

        upgrade_plugin_savepoint(true, 2026120407, 'local', 'courserag');
    }

    return true;
}
