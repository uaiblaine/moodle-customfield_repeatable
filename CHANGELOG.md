# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [v5.3-r2] - Unreleased

Version `2026100504`, release `v5.3-r2`. Version `2026100501` applied the plugins directory's submission
guidelines, after a directory review of a sibling plugin found four defects no CI gate read, and changed
no code path of the plugin: it stamps no core row with its component and shows no native user field, so
the privacy and user-field shapes of that review do not apply.

### Security

- A dictionary column that accepts any code no longer names a code to a viewer who may not read the dictionary, in the
  field's summary, its display and the reports: a teacher could save guessed codes of a restricted dictionary and read
  their names. The viewer sees the code; a codes-only column names its codes to everybody, as before. Requires
  `local_repeatable` 2026100506. No database changes (version `2026100503`).

### Fixed

- Saving a form after a pattern column's mask was changed no longer turns a value nobody touched into another one: a phone
  stored as `0(62) 4502-2464` became `(06) 24502-2464` under `(99) 99999-9999`. A duplicated report, a copied content bank
  item and a question's new version keep it too, and a field of unique values compares it as it is stored. Requires
  `local_repeatable` 2026100507. No database changes (version `2026100504`).
- Sets typed in a custom report's details reach the server: the dialogue sent the form without them, and nothing said so
  (fixed in `local_repeatable` 2026100506).
- A custom report or a content bank item is refused before it is created when its sets do not pass the field's checks,
  with the error under the field. Core creates the object first and does not ask custom fields to validate on
  these forms, so each refused attempt left a report or an item behind. Every other form that shows the field outside
  courses checks it too, the session form of the attendance activity among them, and keeps what its instance already has.
  A form that only offers a shared field as a filter, as Boost Union's smart menu items do, may leave a required one empty.
- Duplicating a report and copying a content bank item keep the sets of the source also when they could not be submitted
  again (a code no longer offered, a dictionary the person cannot read, a field made required since). The copy stopped half
  way, and a content bank item was left without its file.
- Saving a question, which makes a new version of it, keeps a code no longer offered that the version before has: the form
  accepted it and the save refused it, once the new version existed.
- The names of the codes a report or a content bank item has stored are shown in their forms, which never asked for them.
- A required field is marked as required beside its name.
- Dictionary names with multilang tags are shown in the viewer's language in the summary and the reports.
- Entity titles in Report Builder carry a field name as plain text: HTML tags are left out, and the few characters
  that markup or template syntax gives a meaning to are shown as look-alikes (a straight double quote as a
  typographic one, for example). Stored field names are unchanged. No database changes (version `2026100502`).
- **In a dialogue, the table of sets names its error for a screen reader.** Core adds a suffix to the ids it makes there, so the
  table pointed at an error region that did not exist.

### Added

- A `LICENSE` file beside `COPYING.txt`, both the GPL v3 text: the plugins directory requires a
  licence file in the package, and the MAH completeness check still requires `COPYING.txt`.
- `tests/marketplace_readiness_test.php`, the fleet's file-reading test of the directory
  requirements: both licence files ship, only English strings ship, language files are data only,
  the README names the table and the `local_repeatable` dependency, every source file carries the
  boilerplate, and core rows stamped with the component would be covered by the privacy provider.
  Mutation gates CF50-CF56 hold each check.

### Changed

- `lang/pt_br` is left out of the release package (`export-ignore`). It stays in this repository in
  step with `lang/en` and reaches sites through AMOS, as the directory accepts only English strings
  in a package.
- README: *Privacy* becomes *Data stored* (where the value lives, what `customfield_repeatable_set`
  keeps, what rewrites and removes its rows, what a data request exports and a deletion does), and
  *Settings* and *Translations* sections are added.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## [v5.3-r1] - 2026-10-14

Moodle 5.3 branch (`MOODLE_503_STABLE`): version `2026100500`, release `v5.3-r1`, `MATURITY_STABLE`,
`$plugin->supported = [503, 503]`, requires `local_repeatable` 2026100500, CI against core
`MOODLE_503_STABLE`.

First release on the one-branch-per-Moodle-version layout and the first `MATURITY_STABLE` one:
`MOODLE_405_STABLE` (`v4.5-r1`), `MOODLE_501_STABLE` (`v5.1-r1`), `MOODLE_502_STABLE` (`v5.2-r1`,
also `main`) and `MOODLE_503_STABLE` (`v5.3-r1`). Each branch numbers itself in its Moodle version's
namespace (4.5 `20241007XX`, 5.1 `20251006XX`, 5.2 `20260420XX`, 5.3 `20261005XX`), declares
`$plugin->supported` for that version only, requires `local_repeatable` at that branch's version,
and runs CI against its own core branch with the full PHP x database matrix, installing
`local_repeatable` and `local_dictionaries` from their matching branches and `customfield_pattern`
(Moodle 5.1 and later) from its one branch, `main`. `main` keeps its development number,
`2026042002`; the other branches start at counter 00. `install.xml` carries `VERSION="2024100700"`
on every branch.

### Security

- Every save path now runs the form's code checks in `instance_form_save()`: core's web services
  (`core_course_create_courses`, `core_course_update_courses`) and the group and cohort APIs save
  custom field values without `instance_form_validation()`, so a user who could edit an instance but
  not read a restricted dictionary could store one of its codes and read its label back. A value that
  fails the checks is refused with one message that names the field only. The form, web services,
  course upload and group and cohort APIs share one validator construction.
- Deleting a record's or a field's value removes its projection rows and core's data in one transaction.

### Fixed

- The dictionary name-filter options of a shared field in the Report Builder sources list only the
  codes saved in the report's own area (course, cohort, group or grouping), not those of the other
  areas the field is enabled for. Requires local_repeatable 2026042004. Version 2026042002.

### Added

- The `repeatable` custom field type (stage D1 of the repeatable-sets engine plan): column schema
  edited with the engine's column editor in the field's settings, keys holding values locked;
  sets edited with the engine's widget on the instance form, validated with the instance's stored
  payload and the editing user's dictionary rights; value stored in `customfield_data.value`.
- `customfield_repeatable_set`, one projection row per set for reports, kept in step on save,
  instance and field deletion, privacy deletion and course restore (course, group and grouping
  values), with a daily repair task.
- `export_value()`: a compact escaped summary, one line per set (course listings, core's Report
  Builder column, web services).
- Privacy metadata for the projection table and core's custom field privacy callbacks.
- Report Builder sources with one row per set (stage D2, owner decision D2): "Course repeatable sets",
  "Cohort repeatable sets" and "Group and grouping repeatable sets", one entity per repeatable field
  of the area (shared fields enabled for the area included, with that area's values only). Columns
  and filters are available as core decides for its own custom field columns
  (`handler::can_view($field, 0)` of the area); the sources mirror core's courses, cohorts and groups
  datasources (site course excluded) and are offered on PostgreSQL and MySQL/MariaDB only. Version
  2026042001.
