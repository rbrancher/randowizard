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

	const PUBLISHED_KEY = 'ebrevet_options';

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
