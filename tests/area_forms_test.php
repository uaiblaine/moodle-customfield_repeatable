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

namespace customfield_repeatable;

use core_contentbank\external\copy_content;
use core_form\external\dynamic_form;
use core_reportbuilder\form\report as report_form;
use core_reportbuilder\local\helpers\report as report_helper;
use core_reportbuilder\local\models\report as report_model;
use core_user\reportbuilder\datasource\users;
use customfield_repeatable\local\source;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * The areas whose core code saves custom fields without the handler's validation: custom reports and the content bank.
 *
 * Core creates the report or the content first and saves its fields afterwards, with no transaction: a value refused only
 * by the save leaves the new object behind. The forms must refuse it before, and a server-side copy must not be refused.
 * Metadata stays in docblocks, as in the plugin's other tests.
 *
 * @package    customfield_repeatable
 * @category   test
 * @covers     \customfield_repeatable\data_controller
 * @covers     \customfield_repeatable\form\widget_html
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class area_forms_test extends \advanced_testcase {
    /** @var string The field's form element name. */
    private const ELEMENT = 'customfield_tags';

    /** @var string A phone typed under the mask 0(99) 9999-9999, whose zero is a character of the mask. */
    private const EARLIER = '0(62) 4502-2464';

    /** @var string What the mask of {@see self::phone_column()} stores for the same text typed now: another phone. */
    private const MISREAD = '(06) 24502-2464';

    /**
     * Start as the admin.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        data_controller::reset_accepted_values();
    }

    /**
     * A repeatable field "tags" of one area, its one column free text unless told otherwise.
     *
     * @param string $component
     * @param string $area
     * @param array $configdata
     * @param array $columns
     * @return field_controller
     */
    private function area_field(
        string $component,
        string $area,
        array $configdata = [],
        array $columns = [['key' => 'tag', 'label' => 'Tag']]
    ): field_controller {
        $category = $this->getDataGenerator()->create_custom_field_category(['component' => $component, 'area' => $area]);
        return $this->getDataGenerator()->get_plugin_generator('customfield_repeatable')->create_field($columns, [
            'categoryid' => $category->get('id'),
            'shortname' => 'tags',
            'name' => 'Tags',
            'configdata' => $configdata,
        ]);
    }

    /**
     * A codes-only column on the dictionary "langs", or skip without the companion.
     *
     * The dictionary offers "pt", no longer offers "xx", and is restricted to local/dictionaries:view when asked.
     *
     * @param bool $restricted
     * @return array[] The columns.
     */
    private function dictionary_column(bool $restricted = false): array {
        if (!\local_repeatable\local\bridge\dictionaries::lookup_available()) {
            $this->markTestSkipped('local_dictionaries with api::lookup() is not installed.');
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('local_dictionaries');
        $generator->create_domain(['shortname' => 'langs', 'visibility' => (int)!$restricted]);
        $generator->create_item(['domain' => 'langs', 'code' => 'pt', 'label' => 'Portuguese']);
        $generator->create_item(['domain' => 'langs', 'code' => 'xx', 'label' => 'Retired', 'active' => 0]);
        return [['key' => 'tag', 'label' => 'Tag', 'mode' => 'dictionary', 'domain' => 'langs']];
    }

    /**
     * A pattern column whose mask is no longer the one {@see self::EARLIER} was typed under, or skip without the companion.
     *
     * @return array[] The columns.
     */
    private function phone_column(): array {
        if (!\local_repeatable\local\bridge\pattern::available()) {
            $this->markTestSkipped('customfield_pattern with its public API is not installed.');
        }
        return [['key' => 'tag', 'label' => 'Tag', 'mode' => 'pattern',
            'pattern' => ['preset' => 'custom', 'mask' => '(99) 99999-9999']]];
    }

    /**
     * The payload of one set.
     *
     * @param string $tag
     * @return string
     */
    private function payload(string $tag): string {
        return json_encode(['@@ID#1' => ['tag' => $tag]]);
    }

    /**
     * Record a value for an instance below the type, as one saved when its code was still offered.
     *
     * @param field_controller $field
     * @param int $instanceid
     * @param string $value
     * @return void
     */
    private function record_value(field_controller $field, int $instanceid, string $value): void {
        $data = \core_customfield\data_controller::create(0, (object)[
            'instanceid' => $instanceid,
            'contextid' => \core\context\system::instance()->id,
        ], $field);
        $data->set('value', $value);
        $data->save();
    }

    /**
     * What an instance holds: its value, null without a record, and the number of projection rows.
     *
     * @param field_controller $field
     * @param int $instanceid
     * @return array
     */
    private function stored(field_controller $field, int $instanceid): array {
        global $DB;

        $ids = ['fieldid' => $field->get('id'), 'instanceid' => $instanceid];
        $record = $DB->get_record('customfield_data', $ids);
        return [$record ? $record->value : null, $DB->count_records(source::TABLE, $ids)];
    }

    /**
     * Send the report details form as its dialogue does.
     *
     * @param array $data
     * @return array The answer of core_form_dynamic_form.
     */
    private function submit_report(array $data): array {
        return dynamic_form::execute(report_form::class, http_build_query(report_form::mock_ajax_submit($data + [
            'id' => 0,
            'name' => 'My report',
            'source' => users::class,
            'includedefaultsetup' => 0,
            'uniquerows' => 0,
        ])));
    }

    /**
     * The report's dialogue refuses a missing required value beside the field, before any report exists.
     */
    public function test_the_report_dialogue_refuses_before_creating_the_report(): void {
        $field = $this->area_field('core_reportbuilder', 'report', ['required' => 1]);
        $reports = report_model::count_records();

        $refused = $this->submit_report([self::ELEMENT => '{}']);

        $this->assertFalse($refused['submitted']);
        // The table names the region its error is in: a dynamic form adds a suffix to the ids core makes.
        $this->assertSame(1, preg_match('~aria-describedby="([^"]+)"~', $refused['html'], $described));
        $this->assertMatchesRegularExpression(
            '~id="' . preg_quote($described[1], '~') . '"[^>]*>\s*' . get_string('required') . '\s*<~',
            $refused['html']
        );
        $this->assertSame($reports, report_model::count_records());

        // Control: the same dialogue with a set creates one report and stores the set.
        $this->assertTrue($this->submit_report([self::ELEMENT => $this->payload('a')])['submitted']);
        $this->assertSame($reports + 1, report_model::count_records());
        $created = array_values(report_model::get_records([], 'id', 'DESC', 0, 1))[0];
        $this->assertSame([$this->payload('a'), 1], $this->stored($field, (int)$created->get('id')));
    }

    /**
     * Editing a report keeps a code it already has, though no longer offered, and refuses another one.
     */
    public function test_the_report_dialogue_knows_what_the_report_has_stored(): void {
        $field = $this->area_field('core_reportbuilder', 'report', [], $this->dictionary_column());
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Before', 'source' => users::class, 'default' => 0]);
        $this->record_value($field, (int)$report->get('id'), $this->payload('xx'));
        $edit = ['id' => $report->get('id')];

        $kept = $this->submit_report($edit + ['name' => 'After', self::ELEMENT => $this->payload('xx')]);
        $this->assertTrue($kept['submitted'], strip_tags($kept['html'] ?? ''));
        $this->assertSame('After', (new report_model($report->get('id')))->get('name'));

        $refused = $this->submit_report($edit + ['name' => 'Never', self::ELEMENT => $this->payload('zz')]);
        $this->assertFalse($refused['submitted']);
        $this->assertSame('After', (new report_model($report->get('id')))->get('name'));
        $this->assertSame($this->payload('xx'), $this->stored($field, (int)$report->get('id'))[0]);
    }

    /**
     * The report's dialogue preloads the names of the codes it shows, though its form never asks the fields for them.
     */
    public function test_the_report_dialogue_names_the_stored_codes(): void {
        $field = $this->area_field('core_reportbuilder', 'report', [], $this->dictionary_column());
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Report', 'source' => users::class, 'default' => 0]);
        $this->record_value($field, (int)$report->get('id'), $this->payload('pt'));

        $opened = dynamic_form::execute(report_form::class, http_build_query(['id' => $report->get('id')]));

        $this->assertSame(1, preg_match('~<input[^>]*name="' . self::ELEMENT . '"[^>]*>~', $opened['html'], $input));
        $this->assertSame(1, preg_match('~data-labels="([^"]*)"~', $input[0], $labels));
        $this->assertSame(['langs' => ['pt' => 'Portuguese']], json_decode(html_entity_decode($labels[1]), true));
    }

    /**
     * A duplicated report is complete: its sets are copied though a new submission of them would be refused.
     *
     * @dataProvider uncheckable_value_provider
     * @param string|null $tag The code the source holds; null for no value.
     * @param bool $restricted Whether the dictionary is restricted, and the person duplicating may not read it.
     * @param array $configdata
     */
    public function test_duplicating_a_report_copies_its_sets(?string $tag, bool $restricted, array $configdata): void {
        $field = $this->area_field('core_reportbuilder', 'report', $configdata, $this->dictionary_column($restricted));
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Source', 'source' => users::class, 'default' => 0]);
        if ($tag !== null) {
            $this->record_value($field, (int)$report->get('id'), $this->payload($tag));
        }
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('moodle/reportbuilder:editall', CAP_ALLOW, $roleid, \core\context\system::instance());
        $user = $this->getDataGenerator()->create_user();
        role_assign($roleid, $user->id, \core\context\system::instance());
        $this->setUser($user);
        $this->assertFalse(has_capability('local/dictionaries:view', \core\context\system::instance()));

        $copy = report_helper::duplicate_report($report, 'Copy', false, false);

        $expected = $tag === null ? ['', 0] : [$this->payload($tag), 1];
        $this->assertSame($expected, $this->stored($field, (int)$copy->get('id')));

        // Controls: the same value in a request is refused, on a new report and on the object of a copy that was changed.
        $handler = \core_reportbuilder\customfield\report_handler::create();
        $value = $tag === null ? '{}' : $this->payload($tag);
        $other = report_helper::create_report((object)['name' => 'Other', 'source' => users::class], false);
        $this->assert_refused(fn() => $handler->instance_form_save((object)['id' => $other->get('id'), self::ELEMENT => $value]));
        $loaded = $report->to_record();
        $handler->instance_form_before_set_data($loaded);
        $loaded->id = $other->get('id');
        $loaded->{self::ELEMENT} = $this->payload('zz');
        $this->assert_refused(fn() => $handler->instance_form_save($loaded));
        $this->assertSame([null, 0], $this->stored($field, (int)$other->get('id')));
    }

    /**
     * Values a report may hold that its duplicate could not submit.
     *
     * @return array
     */
    public static function uncheckable_value_provider(): array {
        return [
            'a code no longer offered' => ['xx', false, []],
            'a code of a dictionary the person cannot read' => ['pt', true, []],
            'no value, in a field required since' => [null, false, ['required' => 1]],
        ];
    }

    /**
     * Assert a save is refused with the uniform message.
     *
     * @param callable $save
     * @return void
     */
    private function assert_refused(callable $save): void {
        try {
            $save();
        } catch (\moodle_exception $e) {
            $this->assertSame('errorsaverejected', $e->errorcode);
            return;
        }
        $this->fail('The save was not refused.');
    }

    /**
     * A value loaded into an object and changed in the record since is a submission again: the copy is what the record holds.
     */
    public function test_a_copy_is_checked_against_the_record(): void {
        global $DB;

        $field = $this->area_field('core_reportbuilder', 'report', [], $this->dictionary_column());
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Source', 'source' => users::class, 'default' => 0]);
        $other = $generator->create_report(['name' => 'Other', 'source' => users::class, 'default' => 0]);
        $this->record_value($field, (int)$report->get('id'), $this->payload('xx'));
        $handler = \core_reportbuilder\customfield\report_handler::create();
        $load = function () use ($handler, $report, $other): \stdClass {
            $loaded = $report->to_record();
            $handler->instance_form_before_set_data($loaded);
            $loaded->id = $other->get('id');
            return $loaded;
        };

        $loaded = $load();
        $DB->set_field('customfield_data', 'value', $this->payload('pt'), ['instanceid' => $report->get('id')]);
        $this->assert_refused(fn() => $handler->instance_form_save($loaded));
        $this->assertSame([null, 0], $this->stored($field, (int)$other->get('id')));

        // Control: the object loaded from the record as it is now.
        $handler->instance_form_save($load());
        $this->assertSame([$this->payload('pt'), 1], $this->stored($field, (int)$other->get('id')));
    }

    /**
     * A copied content bank item keeps its sets and its file.
     */
    public function test_copying_a_content_bank_item_keeps_its_sets_and_its_file(): void {
        global $CFG, $DB, $USER;

        $field = $this->area_field('core_contentbank', 'content', [], $this->dictionary_column());
        $contents = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_h5p',
            1,
            $USER->id,
            null,
            true,
            $CFG->dirroot . '/h5p/tests/fixtures/filltheblanks.h5p'
        );
        $content = array_shift($contents);
        $this->record_value($field, (int)$content->get_id(), $this->payload('xx'));
        $_POST['sesskey'] = sesskey();

        $result = copy_content::execute($content->get_id(), 'Copy');

        $this->assertSame([], $result['warnings']);
        $copy = (int)$result['id'];
        $this->assertSame('Copy', $DB->get_field('contentbank_content', 'name', ['id' => $copy]));
        $this->assertSame([$this->payload('xx'), 1], $this->stored($field, $copy));
        $this->assertCount(1, get_file_storage()->get_area_files(
            \core\context\system::instance()->id,
            'contentbank',
            'public',
            $copy,
            'id',
            false
        ));
    }

    /**
     * A form over one area's fields that, like the report's and the content bank's, never calls the handler's validation.
     *
     * @param string $component
     * @param string $area
     * @param string $value The submitted value.
     * @param int $instanceid The instance id the submission names.
     * @param int $definedfor The instance the form defines its fields for; 0 as in the report's dialogue.
     * @param bool $idelement Whether the form has an element for the id: the session form of mod_attendance has none.
     * @return \moodleform
     */
    private function form_without_validation(
        string $component,
        string $area,
        string $value,
        int $instanceid = 0,
        int $definedfor = 0,
        bool $idelement = true
    ): \moodleform {
        $customdata = ['component' => $component, 'area' => $area, 'definedfor' => $definedfor, 'idelement' => $idelement];
        $form = new class (null, $customdata) extends \moodleform {
            /**
             * The area's fields, after the hidden id when the form has one.
             *
             * @return void
             */
            protected function definition() {
                if ($this->_customdata['idelement']) {
                    $this->_form->addElement('hidden', 'id', 0);
                    $this->_form->setType('id', PARAM_INT);
                }
                \core_customfield\handler::get_handler($this->_customdata['component'], $this->_customdata['area'])
                    ->instance_form_definition($this->_form, $this->_customdata['definedfor']);
            }
        };
        // The class is anonymous: the name its submission marker carries is what moodleform makes of it.
        $marker = preg_replace('/[^a-z0-9_]/i', '_', get_class($form));
        $form::mock_submit(($instanceid ? ['id' => $instanceid] : []) + [self::ELEMENT => $value], [], 'post', $marker);
        return new $form(null, $customdata);
    }

    /**
     * Any form refuses the value by itself, but the course area's: its form validates, and the upload tool asks for defaults.
     */
    public function test_forms_refuse_by_themselves_but_for_course_defaults(): void {
        $this->area_field('core_contentbank', 'content', ['required' => 1]);
        $this->assertFalse($this->form_without_validation('core_contentbank', 'content', '{}')->is_validated());
        $this->assertTrue($this->form_without_validation('core_contentbank', 'content', $this->payload('a'))->is_validated());

        $this->area_field('core_course', 'course', ['required' => 1]);
        $this->assertTrue($this->form_without_validation('core_course', 'course', '{}')->is_validated());
    }

    /**
     * A shared field built from its id belongs to no area, so its form edits no instance: "Required" does not refuse it.
     *
     * Boost Union's smart menu items list the course fields this way, as optional filters.
     */
    public function test_a_shared_field_outside_any_area_does_not_refuse_the_form(): void {
        $field = $this->area_field('core_customfield', 'shared', ['required' => 1]);
        (new \core_customfield\shared(0, (object)[
            'categoryid' => $field->get('categoryid'),
            'component' => 'core_contentbank',
            'area' => 'content',
            'itemid' => 0,
        ]))->create();
        \core_customfield\handler::reset_caches();
        $form = new class (null, ['fieldid' => (int)$field->get('id')]) extends \moodleform {
            /**
             * The field as smart menu items build it: from its id, for no instance.
             *
             * @return void
             */
            protected function definition() {
                $fieldid = $this->_customdata['fieldid'];
                $field = \core_customfield\field_controller::create($fieldid);
                \core_customfield\api::get_instance_fields_data([$fieldid => $field], 0)[$fieldid]
                    ->instance_form_definition($this->_form);
            }
        };
        $marker = preg_replace('/[^a-z0-9_]/i', '_', get_class($form));
        $form::mock_submit([self::ELEMENT => '{}'], [], 'post', $marker);
        $form = new $form(null, ['fieldid' => (int)$field->get('id')]);
        $this->assertTrue($form->is_submitted());
        $this->assertTrue($form->is_validated());

        // Control: the same field in the area its category is enabled for.
        $this->assertFalse($this->form_without_validation('core_contentbank', 'content', '{}')->is_validated());
        $this->assertTrue($this->form_without_validation('core_contentbank', 'content', $this->payload('a'))->is_validated());
    }

    /**
     * A form defined for an instance decides with what that instance has, though it posts no id.
     */
    public function test_a_form_that_posts_no_id_knows_its_instance(): void {
        $field = $this->area_field('qbank_customfields', 'question', [], $this->dictionary_column());
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $holder = (int)$generator->create_question('shortanswer', null, ['category' => $category->id])->id;
        $other = (int)$generator->create_question('shortanswer', null, ['category' => $category->id])->id;
        $this->record_value($field, $holder, $this->payload('xx'));
        $accepts = fn(int $definedfor, string $tag, int $posted = 0): bool => $this->form_without_validation(
            'qbank_customfields',
            'question',
            $this->payload($tag),
            $posted,
            $definedfor,
            false
        )->is_validated();

        $this->assertTrue($accepts($holder, 'xx'));
        $this->assertFalse($accepts($holder, 'zz'));
        $this->assertFalse($accepts($other, 'xx'));

        // An id somebody adds to the request is not the form's: neither beside the instance it was defined for nor alone.
        $this->assertFalse($accepts($other, 'xx', $holder));
        $this->assertTrue($accepts($holder, 'xx', $other));
        $this->assertFalse($accepts(0, 'xx', $holder));
        // Control: the same submission to a form that has the element, as the report's dialogue.
        $form = $this->form_without_validation('qbank_customfields', 'question', $this->payload('xx'), $holder);
        $this->assertTrue($form->is_validated());
    }

    /**
     * A field of unique values does not find the instance's own value taken when the form posts no id.
     */
    public function test_a_form_that_posts_no_id_keeps_its_unique_value(): void {
        $field = $this->area_field('qbank_customfields', 'question', ['uniquevalues' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $first = (int)$generator->create_question('shortanswer', null, ['category' => $category->id])->id;
        $second = (int)$generator->create_question('shortanswer', null, ['category' => $category->id])->id;
        $this->record_value($field, $first, $this->payload('a'));
        $this->record_value($field, $second, $this->payload('b'));
        $accepts = fn(string $tag): bool => $this->form_without_validation(
            'qbank_customfields',
            'question',
            $this->payload($tag),
            0,
            $first,
            false
        )->is_validated();

        $this->assertTrue($accepts('a'));
        $this->assertFalse($accepts('b'));
    }

    /**
     * A new version of a question keeps a code no longer offered that the version before has: its form accepted it.
     */
    public function test_a_new_question_version_keeps_what_its_form_accepted(): void {
        $field = $this->area_field('qbank_customfields', 'question', [], $this->dictionary_column());
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('shortanswer', null, ['category' => $category->id]);
        $this->record_value($field, (int)$question->id, $this->payload('xx'));
        $handler = \qbank_customfields\customfield\question_handler::create();
        $save = fn(int $id, string $tag) => $handler->instance_form_save((object)[
            'id' => $id,
            self::ELEMENT => $this->payload($tag),
        ]);
        $next = fn(): int => (int)$generator->update_question($question, null, ['name' => 'Next'])->id;

        // The value in a request no form checked is refused for a new question, as before.
        $unchecked = $next();
        $this->assertNotSame((int)$question->id, $unchecked);
        $this->assert_refused(fn() => $save($unchecked, 'xx'));

        $form = $this->form_without_validation('qbank_customfields', 'question', $this->payload('xx'), (int)$question->id);
        $this->assertTrue($form->is_validated());
        $version = $next();
        // Only that value: another one is checked.
        $this->assert_refused(fn() => $save($version, 'zz'));
        $save($version, 'xx');
        $this->assertSame([$this->payload('xx'), 1], $this->stored($field, $version));

        // A question that holds a value is checked against it, whatever a form accepted.
        $holder = $next();
        $this->record_value($field, $holder, $this->payload('pt'));
        $this->assert_refused(fn() => $save($holder, 'xx'));
        $this->assertSame($this->payload('pt'), $this->stored($field, $holder)[0]);

        // A form that refuses leaves nothing accepted.
        $form = $this->form_without_validation('qbank_customfields', 'question', $this->payload('zz'), (int)$question->id);
        $this->assertFalse($form->is_validated());
        $last = $next();
        $this->assert_refused(fn() => $save($last, 'zz'));
        $this->assert_refused(fn() => $save($last, 'xx'));
    }

    /**
     * A pattern value stored under an earlier mask, which the present one would read as another, survives every save of a
     * form nobody touched it in: of the same instance, of a copy and of a question's new version.
     *
     * @dataProvider save_doors_provider
     * @param string $component
     * @param string $area
     */
    public function test_a_value_of_an_earlier_mask_survives_the_save(string $component, string $area): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $field = $this->area_field($component, $area, [], $this->phone_column());
        $earlier = $this->payload(self::EARLIER);
        $misread = $this->payload(self::MISREAD);

        if ($area === 'course') {
            $source = $target = (int)$this->getDataGenerator()->create_course()->id;
            $this->record_value($field, $source, $earlier);
            $loaded = (object)['id' => $source, 'fullname' => 'Another name'];
            \core_course\customfield\course_handler::create()->instance_form_before_set_data($loaded);
            $this->assertSame($earlier, $loaded->{self::ELEMENT});
            $submitted = (array)$loaded;
            $this->assertSame([], \core_course\customfield\course_handler::create()->instance_form_validation($submitted, []));
            update_course((object)$submitted);
            $this->assertSame('Another name', get_course($source)->fullname);
            $unknown = (int)$this->getDataGenerator()->create_course()->id;
            update_course((object)['id' => $unknown, self::ELEMENT => $earlier]);
        } else if ($area === 'report') {
            $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
            $report = $generator->create_report(['name' => 'Source', 'source' => users::class, 'default' => 0]);
            $this->record_value($field, (int)$report->get('id'), $earlier);
            $target = (int)report_helper::duplicate_report($report, 'Copy', false, false)->get('id');
            $unknown = (int)$generator->create_report(['name' => 'New', 'source' => users::class, 'default' => 0])->get('id');
            \core_reportbuilder\customfield\report_handler::create()
                ->instance_form_save((object)['id' => $unknown, self::ELEMENT => $earlier]);
        } else {
            $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
            $category = $generator->create_question_category();
            $question = $generator->create_question('shortanswer', null, ['category' => $category->id]);
            $this->record_value($field, (int)$question->id, $earlier);
            $this->assertTrue($this->form_without_validation($component, $area, $earlier, (int)$question->id)->is_validated());
            $target = (int)$generator->update_question($question, null, ['name' => 'Next'])->id;
            $handler = \qbank_customfields\customfield\question_handler::create();
            $handler->instance_form_save((object)['id' => $target, self::ELEMENT => $earlier]);
            data_controller::reset_accepted_values();
            $unknown = (int)$generator->create_question('shortanswer', null, ['category' => $category->id])->id;
            $handler->instance_form_save((object)['id' => $unknown, self::ELEMENT => $earlier]);
        }

        $this->assertSame([$earlier, 1], $this->stored($field, $target));
        // Control: an instance that nothing was stored for takes the text as typed now.
        $this->assertSame([$misread, 1], $this->stored($field, $unknown));
    }

    /**
     * A cohort's settings, saved with nothing touched in the field, keep a value of an earlier mask.
     */
    public function test_a_cohort_keeps_a_value_of_an_earlier_mask(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $field = $this->area_field('core_cohort', 'cohort', [], $this->phone_column());
        $cohort = $this->getDataGenerator()->create_cohort(['name' => 'Before']);
        $unknown = $this->getDataGenerator()->create_cohort();
        $earlier = $this->payload(self::EARLIER);
        $this->record_value($field, (int)$cohort->id, $earlier);
        $handler = \core_cohort\customfield\cohort_handler::create();

        $loaded = $DB->get_record('cohort', ['id' => $cohort->id], '*', MUST_EXIST);
        $handler->instance_form_before_set_data($loaded);
        $this->assertSame($earlier, $loaded->{self::ELEMENT});
        $submitted = ['name' => 'After'] + (array)$loaded;
        $this->assertSame([], $handler->instance_form_validation($submitted, []));
        cohort_update_cohort((object)$submitted);
        $unknown->{self::ELEMENT} = $earlier;
        cohort_update_cohort($unknown);

        $this->assertSame('After', $DB->get_field('cohort', 'name', ['id' => $cohort->id]));
        $this->assertSame([$earlier, 1], $this->stored($field, (int)$cohort->id));
        // Control: a cohort that nothing was stored for takes the text as typed now.
        $this->assertSame([$this->payload(self::MISREAD), 1], $this->stored($field, (int)$unknown->id));
    }

    /**
     * A copied content bank item has the value its source has stored, also one of an earlier mask.
     */
    public function test_a_copied_content_bank_item_keeps_a_value_of_an_earlier_mask(): void {
        global $CFG, $USER;

        $field = $this->area_field('core_contentbank', 'content', [], $this->phone_column());
        $contents = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_h5p',
            2,
            $USER->id,
            null,
            true,
            $CFG->dirroot . '/h5p/tests/fixtures/filltheblanks.h5p'
        );
        [$source, $unknown] = array_map(static fn($content): int => (int)$content->get_id(), array_values($contents));
        $earlier = $this->payload(self::EARLIER);
        $this->record_value($field, $source, $earlier);
        $_POST['sesskey'] = sesskey();

        $result = copy_content::execute($source, 'Copy');
        $this->assertSame([], $result['warnings']);
        \core_contentbank\customfield\content_handler::create()
            ->instance_form_save((object)['id' => $unknown, self::ELEMENT => $earlier]);

        $this->assertSame([$earlier, 1], $this->stored($field, (int)$result['id']));
        // Control: an item that nothing was stored for takes the text as typed now.
        $this->assertSame([$this->payload(self::MISREAD), 1], $this->stored($field, $unknown));
    }

    /**
     * A field of unique values compares the value the save would keep, not what the present mask reads in it.
     */
    public function test_a_value_of_an_earlier_mask_is_compared_as_it_is_stored(): void {
        $field = $this->area_field('core_course', 'course', ['uniquevalues' => 1], $this->phone_column());
        $holder = (int)$this->getDataGenerator()->create_course()->id;
        $other = (int)$this->getDataGenerator()->create_course()->id;
        $unknown = (int)$this->getDataGenerator()->create_course()->id;
        $earlier = $this->payload(self::EARLIER);
        $this->record_value($field, $holder, $earlier);
        $this->record_value($field, $other, $this->payload(self::MISREAD));
        // This field alone: the site's other course fields expect their own elements in the submission.
        $errors = fn(int $id): array => \core_course\customfield\course_handler::create()
            ->get_instance_fields_data([$field->get('id') => $field], $id)[$field->get('id')]
            ->instance_form_validation(['id' => $id, self::ELEMENT => $earlier], []);

        $this->assertSame([], $errors($holder));
        // Control: typed now for a course without a value, the same text is the other course's phone.
        $this->assertSame([self::ELEMENT => get_string('erroruniquevalues', 'core_customfield')], $errors($unknown));
    }

    /**
     * The saves that hand back a stored value: of the instance itself, of a copy, and of a new version.
     *
     * @return array
     */
    public static function save_doors_provider(): array {
        return [
            'A course saved again' => ['core_course', 'course'],
            'A report duplicated' => ['core_reportbuilder', 'report'],
            'A question of a new version' => ['qbank_customfields', 'question'],
        ];
    }
}
