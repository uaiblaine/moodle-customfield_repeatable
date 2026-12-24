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

use customfield_repeatable\local\field_schema;
use customfield_repeatable\local\source;
use customfield_repeatable\local\summary;
use local_repeatable\local\payload;
use local_repeatable\local\projection\projector;
use local_repeatable\local\schema;

/**
 * Data controller of the repeatable custom field: one instance's sets.
 *
 * The canonical value is one JSON object in {customfield_data}.value, keyed by column key
 * ({@see schema}), e.g. {"@@ID#1": {"language": "pt", "level": "B2"}}; the per-set rows in
 * {customfield_repeatable_set} are a projection for Report Builder
 * ({@see \local_repeatable\local\projection\projector}). Every read decodes the value: a course
 * restore writes it without calling this class.
 *
 * @package    customfield_repeatable
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_controller extends \core_customfield\data_controller {
    /** @var schema|null Column schema, read once from the field. */
    protected ?schema $schema = null;

    /**
     * @var \WeakMap|null Object this type loaded a value into => element name => [the {customfield_data} id it was read
     *                    from, the value]; {@see self::copied_payload()} reads it.
     */
    private static ?\WeakMap $loaded = null;

    /**
     * @var array[] Field id => [the value a form of this request was accepted with, what the instance it was opened on has
     *              stored]; {@see self::payload_accepted_by_the_form()} reads it.
     */
    private static array $accepted = [];

    /**
     * The {customfield_data} column holding the payload: 'value', the text column with no length limit.
     *
     * @return string
     */
    public function datafield(): string {
        return 'value';
    }

    /**
     * No default: an instance without data has no set.
     *
     * Null also keeps core's Report Builder filter from wrapping the column in COALESCE with a
     * default (core_reportbuilder\local\helpers\custom_fields::get_filters()).
     *
     * @return null
     */
    public function get_default_value() {
        return null;
    }

    /**
     * Add the engine widget and the hidden input carrying the value to the instance form.
     *
     * The value travels in a hidden input that the AMD module reads on load and rewrites from the
     * widget on submit. QuickForm prints no error for a hidden element, so it sits in a group named
     * after the element: a validation error keyed by that name renders under the widget, which
     * points at it with aria-describedby.
     *
     * The checks are a rule of the form too, because not every form calls the handler's validation: the
     * report form and the content bank's save without it, and {@see self::instance_form_save()} would refuse the value
     * once core has created the report or the content. The course area is left out: the course form does call the
     * validation, and the course upload tool asks for default values, where a required field may stay empty. So is a
     * shared field that no area's handler listed, whose original component is still core_customfield: a form that builds
     * it from its id edits no instance (Boost Union's smart menu items offer it as an optional filter). An area's
     * handler names its own component ({@see \core_customfield\handler::get_categories_with_fields()}).
     *
     * @param \MoodleQuickForm $mform
     * @return void
     */
    public function instance_form_definition(\MoodleQuickForm $mform) {
        $elementname = $this->get_form_element_name();
        $widget = $this->get_widget();
        $ids = $this->widget_ids();

        $mform->addElement(new form\widget_html(
            $widget->render(
                (string)$this->get_field()->get('name'),
                $ids,
                (bool)$this->get_field()->get_configdata_property('required')
            ),
            $widget,
            $ids,
            fn() => $this->instance_form_definition_after_data($mform)
        ));
        $mform->addGroup(
            [$mform->createElement('hidden', $elementname, '', ['id' => $ids['hiddenid']])],
            $elementname,
            '',
            '',
            false,
            // The id core would make, but without the suffix a dialogue adds: widget_ids() has to name the error region.
            ['id' => 'id_' . $elementname]
        );
        $mform->setType($elementname, PARAM_RAW_TRIMMED);
        $component = $this->get_field()->get_category()->get_original_component();
        if (!in_array($component, ['core_course', 'core_customfield'], true)) {
            $mform->addFormRule(fn(array $data): array|bool => $this->form_rule_errors(
                $data,
                $mform->elementExists('id')
            ) ?: true);
        }
    }

    /**
     * The errors of a submitted form, decided as the area handler's own validation decides them.
     *
     * The instance is the one the form defined this field for: not every form posts its id (the session form of
     * mod_attendance has no such element), and without it a value the instance already has would be refused. A dynamic
     * form (the report's) defines its fields before it knows the instance, for 0: there the submission names it, and only
     * through an element of the form, because a new instance is saved with the value accepted here
     * ({@see self::payload_accepted_by_the_form()}).
     *
     * @param array $data The submitted form data.
     * @param bool $formhasid Whether the form has an 'id' element.
     * @return array Errors by element name.
     */
    private function form_rule_errors(array $data, bool $formhasid): array {
        $field = $this->get_field();
        $category = $field->get_category();
        $handler = \core_customfield\handler::get_handler(
            (string)$category->get_original_component(),
            (string)$category->get_original_area(),
            (int)$category->get_original_itemid()
        );
        $fieldid = (int)$field->get('id');
        $instanceid = (int)$this->get('instanceid');
        if ($instanceid === 0 && $formhasid && is_scalar($data['id'] ?? null)) {
            $instanceid = (int)$data['id'];
        }
        $edited = $handler->get_instance_fields_data([$fieldid => $field], $instanceid)[$fieldid];
        $errors = $edited->instance_form_validation($data, []);
        $value = $data[$this->get_form_element_name()] ?? null;
        unset(self::$accepted[$fieldid]);
        if (!$errors && is_string($value)) {
            self::$accepted[$fieldid] = [clean_param($value, PARAM_RAW_TRIMMED), $edited->stored_payload()];
        }
        return $errors;
    }

    /**
     * What the instance a form was opened on has stored, when the value to save is the one that form was accepted with,
     * now saved for a new instance.
     *
     * Editing a question makes a new one, its next version, and "save as new question" makes another: the form checked the
     * value against what the question it was opened on has stored, and the new question has stored nothing. Checked again,
     * a code kept from there would be refused after core has created the question. An instance that has a record is
     * always checked against it.
     *
     * @param \stdClass $datanew
     * @return string|null Raw JSON, '' when that instance had nothing stored; null when it is not that value.
     */
    private function payload_accepted_by_the_form(\stdClass $datanew): ?string {
        [$value, $stored] = self::$accepted[(int)$this->get_field()->get('id')] ?? [null, null];
        $isaccepted = (int)$this->get('id') === 0 && $datanew->{$this->get_form_element_name()} === $value;
        return $isaccepted ? $stored : null;
    }

    /**
     * Forget what the forms of this process were accepted with, for tests: each one is another request.
     *
     * @return void
     */
    public static function reset_accepted_values(): void {
        self::$accepted = [];
    }

    /**
     * Put the stored payload in the form, pattern values in their displayed (masked) shape.
     *
     * @param \stdClass $instance
     * @return void
     */
    public function instance_form_before_set_data(\stdClass $instance) {
        $elementname = $this->get_form_element_name();
        $value = $this->editing_value((string)($this->get_value() ?? ''));
        $instance->{$elementname} = $value;

        self::$loaded ??= new \WeakMap();
        $loaded = self::$loaded[$instance] ?? [];
        $loaded[$elementname] = [(int)$this->get('id'), $value];
        self::$loaded[$instance] = $loaded;
    }

    /**
     * A stored payload as the form holds it: normalised, pattern values in their displayed (masked) shape.
     *
     * @param string $stored Raw stored payload.
     * @return string
     */
    private function editing_value(string $stored): string {
        $payload = payload::normalise($stored, $this->get_schema());
        return payload::encode($this->get_validator('')->for_editing($payload));
    }

    /**
     * What another instance of this field has stored, when the value to save is the one core copies from it on the server.
     *
     * Duplicating a report and copying a content bank item load the source's values into an object, change the
     * object's id and save that same object. No request carries the value, so it was accepted when the source
     * was saved. The object must be the one this type loaded, its value untouched, and still what the source's record
     * holds: a value from a form or a web service arrives in another object.
     *
     * @param \stdClass $datanew
     * @return string|null Raw JSON, '' when the source has nothing stored; null when it is not a copy.
     */
    private function copied_payload(\stdClass $datanew): ?string {
        global $DB;

        $elementname = $this->get_form_element_name();
        [$dataid, $value] = self::$loaded[$datanew][$elementname] ?? [0, null];
        if ($value === null || $datanew->{$elementname} !== $value) {
            return null;
        }
        $stored = (string)($dataid > 0 ? $DB->get_field('customfield_data', 'value', [
            'id' => $dataid,
            'fieldid' => (int)$this->get_field()->get('id'),
        ]) : '');
        return $value === $this->editing_value($stored) ? $stored : null;
    }

    /**
     * Hand the widget the labels of the codes the form holds.
     *
     * The value is the stored one, or the submitted one after a failed validation; in a dictionary
     * the editing user cannot read, only the codes STORED for this instance get a label
     * ({@see \local_repeatable\form\widget::labels()}). The labels ride on the hidden input,
     * because js_call_amd() warns past 1024 characters.
     *
     * The report and content bank forms never call this: the widget's element does, when it is rendered
     * ({@see form\widget_html::accept()}), and finds the work done on the other forms.
     *
     * @param \MoodleQuickForm $mform
     * @return void
     */
    public function instance_form_definition_after_data(\MoodleQuickForm $mform) {
        $elementname = $this->get_form_element_name();
        if (!$mform->elementExists($elementname)) {
            return;
        }
        $group = $mform->getElement($elementname);
        if (!$group instanceof \MoodleQuickForm_group) {
            return;
        }
        foreach ($group->getElements() as $element) {
            if ($element->getName() === $elementname && $element->getAttribute('data-labels') === null) {
                $stored = $this->get_validator($this->stored_payload())->stored_codes();
                $labels = $this->get_widget()->labels((string)$element->getValue(), $stored);
                $element->updateAttributes([
                    'data-labels' => json_encode((object)$labels, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }
        }
    }

    /**
     * Validate the submitted payload.
     *
     * The engine's validator decides with the payload STORED for this field and instance
     * ({@see self::stored_payload()}), never the submission: a codes-only column accepts a code
     * the dictionary no longer offers only when that code is already stored, and in a dictionary
     * the editing user cannot read every other code gets one uniform error. Core calls this only
     * for the fields the user may edit (core_customfield\handler::instance_form_validation()).
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function instance_form_validation(array $data, array $files): array {
        $elementname = $this->get_form_element_name();
        if (!array_key_exists($elementname, $data)) {
            return [];
        }
        $payload = [];
        $error = $this->submitted_error($data[$elementname], $payload);
        if ($error !== null) {
            return [$elementname => $error];
        }

        // The parent's uniqueness check compares this value with the stored ones: give it the JSON
        // as it would be stored, or '' so that an empty value is not checked.
        $payload = $this->get_validator($this->stored_payload())->for_storage($payload);
        $data[$elementname] = empty($payload) ? '' : payload::encode($payload);
        return parent::instance_form_validation($data, $files);
    }

    /**
     * Save the submitted payload and its projection rows in one delegated transaction.
     *
     * Every save path (the form, web services, the course upload tool, the group and cohort APIs)
     * runs the form's checks first ({@see self::submitted_error()}), with the stored payload and the
     * current user's dictionary rights; a submission that fails them is refused with one uniform
     * message that names the field and nothing the user submitted. A value core copies from another instance is
     * not a submission and is stored as it is ({@see self::copied_payload()}), and one the form accepted is
     * not checked again for a new instance ({@see self::payload_accepted_by_the_form()}). Then the payload is normalised
     * and its pattern values put in their stored shape. An empty payload is stored as '', so core's
     * "is empty" filter and export see no value. Core's restore writes without this class.
     *
     * @param \stdClass $datanew
     * @return void
     * @throws \moodle_exception When the submitted value fails the field's checks.
     */
    public function instance_form_save(\stdClass $datanew) {
        global $DB;

        $elementname = $this->get_form_element_name();
        if (!property_exists($datanew, $elementname)) {
            return;
        }
        // Core's web services and group and cohort APIs save without validating the form: the same
        // checks run here, so no path stores a code the editing user could not have submitted.
        $payload = [];
        $origin = $this->copied_payload($datanew) ?? $this->payload_accepted_by_the_form($datanew);
        if ($origin !== null) {
            $payload = payload::normalise($datanew->{$elementname}, $this->get_schema());
        } else if ($this->submitted_error($datanew->{$elementname}, $payload) !== null) {
            throw new \moodle_exception('errorsaverejected', 'customfield_repeatable', '', format_string(
                (string)$this->get_field()->get('name'),
                true,
                ['context' => \context_system::instance()]
            ));
        }
        // A new instance has nothing stored: what the engine may not turn into another value is what its source has.
        $payload = $this->get_validator($origin ?? $this->stored_payload())->for_storage($payload);

        $submitted = clone $datanew;
        $submitted->{$elementname} = empty($payload) ? '' : payload::encode($payload);

        $transaction = $DB->start_delegated_transaction();
        $this->set('valueformat', FORMAT_PLAIN);
        $this->set('valuetrust', 0);
        parent::instance_form_save($submitted);
        projector::sync(
            new source(),
            (int)$this->get('id'),
            (int)$this->get_field()->get('id'),
            (int)$this->get('instanceid'),
            $payload
        );
        $transaction->allow_commit();
    }

    /**
     * Delete the instance's value and its projection rows.
     *
     * Core calls this from core_customfield\handler::delete_instance() (course and cohort deletion,
     * the question bank's observer).
     *
     * @return bool
     */
    public function delete() {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $dataid = (int)$this->get('id');
        if ($dataid > 0) {
            $DB->delete_records(source::TABLE, ['dataid' => $dataid]);
        }
        $result = parent::delete();
        $transaction->allow_commit();
        return $result;
    }

    /**
     * Whether a value holds no set.
     *
     * Core's own test only compares the text with '', which would count '{}' as filled.
     *
     * @param mixed $value
     * @return bool
     */
    protected function is_empty($value): bool {
        return empty(payload::normalise($value, $this->get_schema()));
    }

    /**
     * The value as core shows it: the compact escaped summary, one line per set (owner decision D4).
     *
     * Core prints it unescaped in course listings, its Report Builder column and web services, so
     * it is built by {@see summary::html()}, never by format_text() over the raw JSON.
     *
     * @return string|null Null when the instance has no set.
     */
    public function export_value() {
        $value = $this->get_value();
        if ($this->is_empty($value)) {
            return null;
        }
        return summary::html($this->get_schema(), (string)$value, fn(string $domain): bool => $this->can_read_domain($domain));
    }

    /**
     * The sets in the engine's plain list.
     *
     * @return string HTML; '' when the instance has no set.
     */
    public function display(): string {
        $dataid = (int)$this->get('id');
        $renderer = new \local_repeatable\output\sets_renderer(
            $this->get_schema(),
            (string)($this->get_value() ?? ''),
            (string)$this->get_field()->get('name'),
            'customfield-repeatable-display-' . (int)$this->get_field()->get('id') . '-' . (int)$this->get('instanceid'),
            fn(): array => (new source())->projection_rows_of_record($dataid),
            null,
            null,
            fn(string $domain): bool => $this->can_read_domain($domain)
        );
        return $renderer->render(\local_repeatable\output\sets_renderer::LAYOUT_PLAIN);
    }

    /**
     * Rebuild this record's projection after a course restore wrote its value.
     *
     * core_course\customfield\course_handler::restore_instance_data_from_backup() writes the value
     * directly; core then calls this on every data controller of the instance the restoring user
     * may see (core_customfield\handler::restore_define_structure()), so only the record restored
     * now is rebuilt. Fields the user may not see, and groups and groupings, are rebuilt by the
     * course_restored observer ({@see observer::course_restored()}).
     *
     * @param \restore_structure_step $step
     * @param int $newid The restored {customfield_data} id.
     * @param int $oldid The id in the backup.
     * @return void
     */
    public function restore_define_structure(\restore_structure_step $step, int $newid, int $oldid): void {
        if ((int)$this->get('id') !== $newid) {
            return;
        }
        $schema = field_schema::parse($this->get_field()->get('configdata'));
        if ($schema !== null) {
            projector::reproject_record(new source(), $newid, $schema);
        }
    }

    /**
     * The first error of a submitted value, as the form validation reports it.
     *
     * The one place the engine validator is built for a submission, shared by the form
     * ({@see self::instance_form_validation()}) and every other save path
     * ({@see self::instance_form_save()}), so they cannot drift: the payload STORED for this field and
     * instance, the current user's dictionary rights, and the field's required flag.
     *
     * @param mixed $raw The submitted value.
     * @param array $payload Set to the normalised payload.
     * @return string|null The error text, null when the value passes.
     */
    private function submitted_error($raw, array &$payload): ?string {
        $validator = $this->get_validator($this->stored_payload());
        if (is_string($raw) || $raw === null) {
            $rawerror = $validator->raw_error((string)$raw);
            if ($rawerror !== null) {
                return $rawerror;
            }
        }
        $payload = payload::normalise($raw, $this->get_schema());
        return $validator->error($payload, (bool)$this->get_field()->get_configdata_property('required'));
    }

    /**
     * The payload stored for this field and instance, as recorded.
     *
     * Read from {customfield_data} by this controller's id, and only when that row belongs to this
     * field and this instance: the course upload tool builds a controller with a made-up id, and
     * nothing a caller set on the controller counts as stored.
     *
     * @return string Raw JSON; '' when nothing is stored.
     */
    protected function stored_payload(): string {
        global $DB;

        $dataid = (int)$this->get('id');
        if ($dataid <= 0) {
            return '';
        }
        $value = $DB->get_field('customfield_data', 'value', [
            'id' => $dataid,
            'fieldid' => (int)$this->get_field()->get('id'),
            'instanceid' => (int)$this->get('instanceid'),
        ]);
        return $value === false ? '' : (string)$value;
    }

    /**
     * Whether customfield_pattern offers the API pattern columns need.
     *
     * The one seam between this field and {@see \local_repeatable\local\bridge\pattern::available()},
     * so tests can run the field as if the plugin were absent.
     *
     * @return bool
     */
    protected function pattern_available(): bool {
        return \local_repeatable\local\bridge\pattern::available();
    }

    /**
     * Whether the companion offers the API dictionary columns need on the edit form.
     *
     * The one seam between this field and {@see \local_repeatable\local\bridge\dictionaries::lookup_available()},
     * so tests can run the field as if the companion were absent.
     *
     * @return bool
     */
    protected function companion_available(): bool {
        return \local_repeatable\local\bridge\dictionaries::lookup_available();
    }

    /**
     * Whether the current user, editing or viewing, may search a domain, as the companion's search service decides.
     *
     * Every code check and label that could tell a user something about a dictionary they cannot
     * read is decided on this: the engine's validator, widget and renderer and the summary get it as their
     * "can read" callable.
     *
     * @param string $domain
     * @return bool
     */
    protected function can_read_domain(string $domain): bool {
        return $this->companion_available() && \local_dictionaries\api::can_read($domain);
    }

    /**
     * The field's column schema.
     *
     * @return schema
     */
    protected function get_schema(): schema {
        if ($this->schema === null) {
            $this->schema = field_schema::from_field($this->get_field());
        }
        return $this->schema;
    }

    /**
     * The engine validator of this field, deciding with what the custom field adapter knows.
     *
     * @param string $storedpayload The payload stored for this instance ({@see self::stored_payload()}),
     *                              '' only to show a value: a save or a comparison needs the stored one.
     * @return \local_repeatable\local\validator
     */
    protected function get_validator(string $storedpayload): \local_repeatable\local\validator {
        return new \local_repeatable\local\validator(
            $this->get_schema(),
            $storedpayload,
            fn(string $domain): bool => $this->can_read_domain($domain),
            $this->companion_available(),
            $this->pattern_available()
        );
    }

    /**
     * The engine widget of this field, deciding with what the custom field adapter knows.
     *
     * @return \local_repeatable\form\widget
     */
    protected function get_widget(): \local_repeatable\form\widget {
        return new \local_repeatable\form\widget(
            $this->get_schema(),
            fn(string $domain): bool => $this->can_read_domain($domain),
            $this->companion_available(),
            $this->pattern_available()
        );
    }

    /**
     * The ids the widget needs: its wrapper, the hidden input and the error region of its group.
     *
     * The wrapper id carries the field and instance ids, so several repeatable fields share one
     * form. The error id mirrors core's: a group's region is "fgroup_id_error_<name>"
     * ({@see \templatable_form_element}).
     *
     * @return array
     */
    protected function widget_ids(): array {
        $elementname = $this->get_form_element_name();
        return [
            'wrapperid' => 'customfield-repeatable-' . (int)$this->get_field()->get('id') . '-' . (int)$this->get('instanceid'),
            'hiddenid' => 'id_' . $elementname,
            'errorid' => 'fgroup_id_error_' . $elementname,
        ];
    }
}
