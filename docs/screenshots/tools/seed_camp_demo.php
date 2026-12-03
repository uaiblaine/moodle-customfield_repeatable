<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Seed the demo data behind the CAMP listing screenshots (development sites only, CLI).
 *
 * Builds a course custom field category "Course details" with two repeatable fields
 * ("Course instructors": name, role, contact; "Schedule": session, date, room), a course
 * category "Faculty of Science" (idnumber CRDEMO) and three courses (shortname CRDEMO-*) with
 * their sets filled in through the course handler, as the course settings form saves them, and a
 * custom report "Course instructors by set" (one row per instructor) on the plugin's course source,
 * limited to the CRDEMO courses.
 *
 * Idempotent and additive: every record is found again by the prefix CRDEMO or crdemo_ (the report by
 * its name, the
 * custom field category through its field shortnames crdemo_*, the course category idnumber,
 * course shortnames and idnumbers). A second run creates nothing and never changes a record it did not create.
 *
 * Usage, piped into the stack's webserver container:
 *   docker exec -i -u www-data m503-webserver-1 php < docs/screenshots/tools/seed_camp_demo.php
 *
 * @package    customfield_repeatable
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

\core\session\manager::set_user(get_admin());

$gen = new testing_data_generator();
$core = $gen->get_plugin_generator('core_customfield');
$repeatable = $gen->get_plugin_generator('customfield_repeatable');
$handler = \core_course\customfield\course_handler::create();

// The custom field category: the one holding the crdemo_* fields, else a new one.
$categoryname = 'Course details';
$categoryid = (int)$DB->get_field_sql(
    "SELECT MIN(categoryid) FROM {customfield_field} WHERE " . $DB->sql_like('shortname', ':prefix'),
    ['prefix' => 'crdemo\\_%']
);
if ($categoryid) {
    echo "found custom field category $categoryname ($categoryid)\n";
} else {
    $categoryid = (int)$core->create_category([
        'name' => $categoryname,
        'component' => 'core_course',
        'area' => 'course',
        'itemid' => 0,
    ])->get('id');
    echo "created custom field category $categoryname ($categoryid)\n";
}

// The two repeatable fields, keyed by shortname.
$fielddefs = [
    'crdemo_instructors' => [
        'name' => 'Course instructors',
        'description' => 'The people who teach the course, with their role and how to reach them.',
        'columns' => [
            ['key' => 'name', 'label' => 'Name', 'title' => true],
            ['key' => 'role', 'label' => 'Role', 'subline' => true],
            ['key' => 'contact', 'label' => 'Contact', 'subline' => true],
        ],
    ],
    'crdemo_schedule' => [
        'name' => 'Schedule',
        'description' => 'Class sessions with their date and room.',
        'columns' => [
            ['key' => 'session', 'label' => 'Session', 'title' => true],
            ['key' => 'date', 'label' => 'Date', 'subline' => true],
            ['key' => 'room', 'label' => 'Room', 'subline' => true],
        ],
    ],
];
foreach ($fielddefs as $shortname => $def) {
    $existing = $DB->get_record('customfield_field', ['shortname' => $shortname, 'categoryid' => $categoryid]);
    if ($existing) {
        echo "found field $shortname ({$existing->id})\n";
        continue;
    }
    $field = $repeatable->create_field($def['columns'], [
        'categoryid' => $categoryid,
        'shortname' => $shortname,
        'name' => $def['name'],
        'description' => $def['description'],
    ]);
    echo "created field $shortname (" . $field->get('id') . ")\n";
}

// The course category.
$coursecat = $DB->get_record('course_categories', ['idnumber' => 'CRDEMO']);
if ($coursecat) {
    echo "found course category Faculty of Science ({$coursecat->id})\n";
} else {
    $coursecat = $gen->create_category([
        'name' => 'Faculty of Science',
        'idnumber' => 'CRDEMO',
        'description' => 'Courses of the Faculty of Science.',
    ]);
    echo "created course category Faculty of Science ({$coursecat->id})\n";
}

/**
 * A payload of sets, keyed as the widget keys them.
 *
 * @param array $sets List of sets: column key => value.
 * @return string
 */
function crdemo_payload(array $sets): string {
    $payload = [];
    foreach (array_values($sets) as $index => $set) {
        $payload['@@ID#' . ($index + 1)] = $set;
    }
    return json_encode($payload);
}

$courses = [
    'CRDEMO-BIO101' => [
        'summary' => 'An introduction to the structure and function of cells, with weekly laboratory work.',
        'fullname' => 'Introduction to Cell Biology',
        'instructors' => [
            ['name' => 'Maya Chen', 'role' => 'Course lead', 'contact' => 'Ext. 4102'],
            ['name' => 'Daniel Okafor', 'role' => 'Lab instructor', 'contact' => 'Ext. 4107'],
            ['name' => 'Priya Raman', 'role' => 'Teaching assistant', 'contact' => 'Ext. 4115'],
        ],
        'schedule' => [
            ['session' => 'Lecture', 'date' => 'Mondays, 09:00', 'room' => 'Hall A'],
            ['session' => 'Laboratory', 'date' => 'Wednesdays, 14:00', 'room' => 'Lab 2.04'],
            ['session' => 'Tutorial', 'date' => 'Fridays, 11:00', 'room' => 'Room 3.12'],
        ],
    ],
    'CRDEMO-CHEM210' => [
        'summary' => 'Reaction mechanisms and synthesis strategies in organic chemistry, with laboratory practice.',
        'fullname' => 'Organic Chemistry II',
        'instructors' => [
            ['name' => 'Elena Marsh', 'role' => 'Course lead', 'contact' => 'Ext. 5201'],
            ['name' => 'Tomas Berg', 'role' => 'Lab instructor', 'contact' => 'Ext. 5208'],
        ],
        'schedule' => [
            ['session' => 'Lecture', 'date' => 'Tuesdays, 10:00', 'room' => 'Hall B'],
            ['session' => 'Laboratory', 'date' => 'Thursdays, 13:00', 'room' => 'Lab 1.08'],
        ],
    ],
    'CRDEMO-PHYS150' => [
        'summary' => 'Mechanics, waves and thermodynamics for first-year engineering students.',
        'fullname' => 'Physics for Engineers',
        'instructors' => [
            ['name' => 'Hannah Kowalski', 'role' => 'Course lead', 'contact' => 'Ext. 3301'],
            ['name' => 'Samuel Adeyemi', 'role' => 'Teaching assistant', 'contact' => 'Ext. 3306'],
        ],
        'schedule' => [
            ['session' => 'Lecture', 'date' => 'Mondays, 11:00', 'room' => 'Hall C'],
            ['session' => 'Problem class', 'date' => 'Wednesdays, 09:00', 'room' => 'Room 2.01'],
            ['session' => 'Laboratory', 'date' => 'Fridays, 14:00', 'room' => 'Lab 3.02'],
        ],
    ],
];
foreach ($courses as $shortname => $def) {
    $existing = $DB->get_record('course', ['shortname' => $shortname]);
    if ($existing) {
        echo "found course $shortname ({$existing->id})\n";
        continue;
    }
    $course = $gen->create_course([
        'shortname' => $shortname,
        'idnumber' => $shortname,
        'fullname' => $def['fullname'],
        'summary' => $def['summary'],
        'category' => $coursecat->id,
        'customfield_crdemo_instructors' => crdemo_payload($def['instructors']),
        'customfield_crdemo_schedule' => crdemo_payload($def['schedule']),
    ]);
    echo "created course $shortname ({$course->id})\n";
}

// The custom report: one row per instructor, limited to the demo courses.
$reportname = 'Course instructors by set';
if ($DB->record_exists('reportbuilder_report', ['name' => $reportname])) {
    echo "found report $reportname\n";
} else {
    $rbgen = $gen->get_plugin_generator('core_reportbuilder');
    $report = $rbgen->create_report([
        'name' => $reportname,
        'source' => \customfield_repeatable\reportbuilder\datasource\course_sets::class,
        'default' => 0,
    ]);
    $columns = [
        'course:coursefullnamewithlink',
        'repeatable_crdemo_instructors:setnumber',
        'repeatable_crdemo_instructors:name',
        'repeatable_crdemo_instructors:role',
        'repeatable_crdemo_instructors:contact',
    ];
    foreach ($columns as $index => $identifier) {
        $rbgen->create_column([
            'reportid' => $report->get('id'),
            'uniqueidentifier' => $identifier,
            'sortenabled' => (int)($index < 2),
            'sortorder' => $index < 2 ? $index + 1 : null,
        ]);
    }
    $rbgen->create_condition([
        'reportid' => $report->get('id'),
        'uniqueidentifier' => 'course:shortname',
    ]);
    $report->set('conditiondata', json_encode([
        'course:shortname_operator' => \core_reportbuilder\local\filters\text::STARTS_WITH,
        'course:shortname_value' => 'CRDEMO',
    ]));
    $report->update();
    echo "created report $reportname (" . $report->get('id') . ")\n";
}
