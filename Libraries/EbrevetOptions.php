<?php

//    Randonneuring.org Website Software
//    Copyright (C) 2026 randowizard-harness contributors
//
//    This program is free software: you can redistribute it and/or modify
//    it under the terms of the GNU Affero General Public License as published by
//    the Free Software Foundation, either version 3 of the License, or
//    (at your option) any later version.
//
//    This program is distributed in the hope that it will be useful,
//    but WITHOUT ANY WARRANTY; without even the implied warranty of
//    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//    GNU Affero General Public License for more details.
//
//    https://randonneuring.org/LICENSE.txt
//
//    You should have received a copy of the GNU Affero General Public License
//    along with this program.  If not, see <https://www.gnu.org/licenses/>.

namespace App\Libraries;

// eBrevet options set by the organizer for a region, an event or a single
// control. A more specific level overrides a broader one, option by option.
// Options are published in the event JSON for eBrevet to apply.
//
// This class only works on arrays that have already been fetched; it does
// no database or network access.

class EbrevetOptions
{

	// option name => type
	const OPTIONS = [
		'proximity_radius' => 'radius',          // integer metres, > 0
		'ignore_open_close_times' => 'bool',
		'start_codes_disabled' => 'bool',
	];

	// option name => label on the organizer's editing form
	const LABELS = [
		'proximity_radius' => 'Proximity radius (m)',
		'ignore_open_close_times' => 'Ignore open/close times',
		'start_codes_disabled' => 'Disable start codes',
	];

	const PUBLISHED_KEY = 'ebrevet_options';

	// Name of the nullable text column holding the options as a JSON object,
	// on both the region and the event table.
	const COLUMN = 'ebrevet_options';

	// Aliases of the region and event columns in the joined event row, since
	// both tables have a column of the same name.
	const REGION_COLUMN_ALIAS = 'region_ebrevet_options_text';
	const EVENT_COLUMN_ALIAS = 'event_ebrevet_options_text';

	// Form values of a flag: not set (inherit from the broader level), yes, no.
	const FLAG_VALUES = ['' => 'Not set', '1' => 'Yes', '0' => 'No'];

	// Returns a list of problems with $options, empty if all are valid.
	// A null value means "not set" and is not a problem.
	public function validate($options)
	{
		$errors = [];
		if (!is_array($options)) {
			return ['eBrevet options must be an array.'];
		}
		foreach ($options as $name => $value) {
			$error = $this->option_error($name, $value);
			if ($error !== null) $errors[] = $error;
		}
		return $errors;
	}

	// Per option: the control value if set, else the event value, else the
	// region value. Options set at no level are absent. Invalid entries are
	// ignored at every level.
	public function resolve($region = [], $event = [], $control = [])
	{
		return array_merge(
			$this->valid_options($region),
			$this->valid_options($event),
			$this->valid_options($control)
		);
	}

	// Adds resolved options to a published event: region and event options on
	// the event itself, control options on the entry of that control only.
	// $control_options is keyed by index into $published['controls'].
	// Nothing is added where no option is set.
	public function publish($published, $region = [], $event = [], $control_options = [])
	{
		$event_options = $this->resolve($region, $event);
		if (!empty($event_options)) {
			$published[self::PUBLISHED_KEY] = $event_options;
		}

		if (is_array($control_options) && isset($published['controls']) && is_array($published['controls'])) {
			foreach ($control_options as $i => $options) {
				if (!array_key_exists($i, $published['controls'])) continue;
				$options = $this->resolve([], [], $options);
				if (!empty($options)) {
					$published['controls'][$i][self::PUBLISHED_KEY] = $options;
				}
			}
		}

		return $published;
	}

	// Options stored in a column value. Missing, malformed or invalid entries
	// are dropped; valid entries beside them are kept. Never throws.
	public function decode($text)
	{
		if (!is_string($text) || trim($text) === '') return [];
		$options = json_decode($text, true);
		if (!is_array($options)) return [];
		return $this->valid_options($options);
	}

	// The column value to store: a JSON object of the valid options, or null
	// if there are none.
	public function encode($options)
	{
		$options = $this->valid_options($options);
		if (empty($options)) return null;
		return json_encode($options, JSON_UNESCAPED_SLASHES);
	}

	// The region and event options of a joined event row, in the form
	// published_edata() reads them.
	public function publish_input($row)
	{
		if (!is_array($row)) $row = [];
		return [
			'region_ebrevet_options' => $this->decode($row[self::REGION_COLUMN_ALIAS] ?? null),
			'event_ebrevet_options' => $this->decode($row[self::EVENT_COLUMN_ALIAS] ?? null),
		];
	}

	// Problems with the organizer's form input, empty if there are none.
	// $input is keyed by option name: radius text, and "", "1" or "0" per flag.
	public function validate_form($input)
	{
		$errors = [];
		if (!is_array($input)) return $errors;
		foreach (self::OPTIONS as $name => $type) {
			$value = $this->form_text($input, $name);
			if ($value === null) {
				$errors[] = self::LABELS[$name] . ' is not valid.';
				continue;
			}
			if ($value === '') continue;
			switch ($type) {
				case 'radius':
					if ($this->form_radius($value) === null) {
						$errors[] = self::LABELS[$name] . ' must be a positive whole number of metres.';
					}
					break;
				case 'bool':
					if (!array_key_exists($value, self::FLAG_VALUES)) {
						$errors[] = self::LABELS[$name] . ' must be Not set, Yes or No.';
					}
					break;
			}
		}
		return $errors;
	}

	// Options from the organizer's form input. Blank means not set, so the
	// option is absent; "0" for a flag is kept as false. Values that
	// validate_form() reports are left out.
	public function from_form($input)
	{
		$options = [];
		if (!is_array($input)) return $options;
		foreach (self::OPTIONS as $name => $type) {
			$value = $this->form_text($input, $name);
			if ($value === null || $value === '') continue;
			switch ($type) {
				case 'radius':
					$radius = $this->form_radius($value);
					if ($radius !== null) $options[$name] = $radius;
					break;
				case 'bool':
					if ($value === '1') $options[$name] = true;
					if ($value === '0') $options[$name] = false;
					break;
			}
		}
		return $options;
	}

	// Field definitions for the editing forms: name, label, type and the
	// allowed form values (null for the radius, a positive whole number).
	public function form_fields()
	{
		$fields = [];
		foreach (self::OPTIONS as $name => $type) {
			$fields[] = [
				'name' => $name,
				'label' => self::LABELS[$name],
				'type' => $type,
				'values' => ($type == 'bool') ? self::FLAG_VALUES : null,
			];
		}
		return $fields;
	}

	// Form values for a stored column value, keyed by option name.
	public function form_values($text)
	{
		$values = [];
		foreach ($this->decode($text) as $name => $value) {
			if (is_bool($value)) $value = $value ? '1' : '0';
			$values[$name] = (string)$value;
		}
		return $values;
	}

	// HTML for the editing form; the options are posted as an array named $field.
	public function form_html($text, $field = self::COLUMN)
	{
		$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
		$values = $this->form_values($text);
		$html = '';
		foreach ($this->form_fields() as $f) {
			$name = $h($field . '[' . $f['name'] . ']');
			$id = $h($field . '_' . $f['name']);
			$value = $values[$f['name']] ?? '';
			$html .= "<div><label for='$id'>" . $h($f['label']) . "</label> ";
			if ($f['values'] === null) {
				$html .= "<input type='number' min='1' step='1' id='$id' name='$name' value='" . $h($value) . "' />";
			} else {
				$html .= "<select id='$id' name='$name'>";
				foreach ($f['values'] as $v => $label) {
					$selected = ((string)$v === $value) ? ' selected' : '';
					$html .= "<option value='" . $h($v) . "'$selected>" . $h($label) . "</option>";
				}
				$html .= "</select>";
			}
			$html .= "</div>";
		}
		return $html;
	}

	// For Grocery CRUD before-insert and before-update callbacks: turns the
	// posted form field into the column value. Returns false, so nothing is
	// saved, when validate_form() reports a problem.
	public function before_save($stateParameters, $field = self::COLUMN)
	{
		if (!is_array($stateParameters->data) || !array_key_exists($field, $stateParameters->data)) {
			return $stateParameters;
		}
		$posted = $stateParameters->data[$field];
		if (is_array($posted)) {
			if (!empty($this->validate_form($posted))) return false;
			$stateParameters->data[$field] = $this->encode($this->from_form($posted));
		} else {
			$stateParameters->data[$field] = $this->encode($this->decode($posted));
		}
		return $stateParameters;
	}

	// Trimmed form text of an option: '' if absent, null if not text.
	private function form_text($input, $name)
	{
		$value = $input[$name] ?? '';
		if (!is_string($value) && !is_int($value)) return null;
		return trim((string)$value);
	}

	// A positive whole number of metres from form text, else null.
	private function form_radius($value)
	{
		if (!ctype_digit($value)) return null;
		$value = ltrim($value, '0');
		if ($value === '' || strlen($value) > 9) return null;
		return (int)$value;
	}

	private function valid_options($options)
	{
		$valid = [];
		if (!is_array($options)) return $valid;
		foreach ($options as $name => $value) {
			if ($value === null) continue;
			if ($this->option_error($name, $value) === null) {
				$valid[$name] = $value;
			}
		}
		return $valid;
	}

	private function option_error($name, $value)
	{
		if (!is_string($name) || !array_key_exists($name, self::OPTIONS)) {
			return "Unknown eBrevet option: $name";
		}
		if ($value === null) return null;

		switch (self::OPTIONS[$name]) {
			case 'radius':
				if (!is_int($value) || $value <= 0) {
					return "eBrevet option $name must be a positive whole number of metres.";
				}
				break;
			case 'bool':
				if (!is_bool($value)) {
					return "eBrevet option $name must be true or false.";
				}
				break;
		}
		return null;
	}
}
