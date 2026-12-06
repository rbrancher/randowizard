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

// Groups and orders event rows (as returned by the Event model) for the
// public all-events page and the homepage. No database access: callers
// pass in the rows and the current time.

class EventDirectory
{

	const UPCOMING = 'upcoming';
	const UNDERWAY = 'underway';
	const COMPLETED = 'completed';

	// Overall time limit for an event of the given distance.
	public static function cutoffDuration($distance_km)
	{
		$speed_limits = [
			['d' => 200, 'min' => 15, 'max' => 34],
			['d' => 400, 'min' => 15, 'max' => 32],
			['d' => 600, 'min' => 15, 'max' => 30],
			['d' => 1000, 'min' => 11.428, 'max' => 28],
			['d' => 1300, 'min' => 13.333, 'max' => 26],
			['d' => 1E99, 'min' => 200 / 24, 'max' => 30]
		];
		$prev = 0;
		$close = 0;
		foreach ($speed_limits as $limit) {
			$segment = min($distance_km, $limit['d']) - $prev;
			$close += ($segment) / $limit['min'];
			$prev += $segment;
			if ($distance_km < $limit['d']) break;
		}

		$minutes = floor($close * 60);

		return new \DateInterval("PT" . $minutes . "M");
	}

	public static function timezone($event)
	{
		return new \DateTimeZone($event['timezone_name'] ?? $event['event_timezone_name']);
	}

	public static function startDatetime($event)
	{
		return new \DateTimeImmutable($event['start_datetime'], self::timezone($event));
	}

	public static function cutoffDatetime($event)
	{
		return self::startDatetime($event)->add(self::cutoffDuration($event['distance']));
	}

	// Same boundaries as Event::isUnderwayQ: underway from the start instant
	// through the cutoff instant, inclusive.
	public static function classify($event, \DateTimeInterface $now)
	{
		if (self::startDatetime($event) > $now) return self::UPCOMING;
		if (self::cutoffDatetime($event) < $now) return self::COMPLETED;
		return self::UNDERWAY;
	}

	public static function statusQ($event, $attribute)
	{
		return strpos($event['status'] ?? '', $attribute) !== false;
	}

	public static function isHidden($event)
	{
		return self::statusQ($event, 'hidden');
	}

	public static function isCanceled($event)
	{
		return self::statusQ($event, 'canceled');
	}

	public static function eventCode($event)
	{
		return $event['region_id'] . '-' . ($event['event_id'] ?? $event['id']);
	}

	public static function startText($event)
	{
		return self::startDatetime($event)->format("M j @ H:i T");
	}

	// Rows that may be shown at all: not hidden, and with a start time.
	private static function visible($events)
	{
		return array_values(array_filter($events, function ($event) {
			return !self::isHidden($event) && !empty($event['start_datetime']);
		}));
	}

	private static function sortByStart(&$events, $descending = false)
	{
		usort($events, function ($a, $b) use ($descending) {
			$cmp = self::startDatetime($a)->getTimestamp() <=> self::startDatetime($b)->getTimestamp();
			if ($cmp == 0) $cmp = self::eventCode($a) <=> self::eventCode($b);
			return $descending ? -$cmp : $cmp;
		});
	}

	// Returns one entry per club with visible events, ranked by upcoming
	// count, then completed count (both descending), then club name.
	// Canceled events are listed (flagged 'canceled') but not counted.
	public static function byClub($events, \DateTimeInterface $now)
	{
		$clubs = [];
		foreach (self::visible($events) as $event) {
			$club_acp_code = $event['region_id'];
			if (!isset($clubs[$club_acp_code])) {
				$clubs[$club_acp_code] = [
					'club_acp_code' => $club_acp_code,
					'club_name' => $event['club_name'] ?? '',
					'upcoming_count' => 0,
					'completed_count' => 0,
					self::UPCOMING => [],
					self::UNDERWAY => [],
					self::COMPLETED => [],
				];
			}

			$state = self::classify($event, $now);
			$canceled = self::isCanceled($event);
			$event['canceled'] = $canceled;
			$event['event_code'] = self::eventCode($event);
			$event['start_text'] = self::startText($event);
			$clubs[$club_acp_code][$state][] = $event;

			if (!$canceled && $state == self::UPCOMING) $clubs[$club_acp_code]['upcoming_count']++;
			if (!$canceled && $state == self::COMPLETED) $clubs[$club_acp_code]['completed_count']++;
		}

		foreach ($clubs as &$club) {
			self::sortByStart($club[self::UPCOMING]);
			self::sortByStart($club[self::UNDERWAY]);
			self::sortByStart($club[self::COMPLETED], true);
		}
		unset($club);

		$clubs = array_values($clubs);
		usort($clubs, function ($a, $b) {
			return [$b['upcoming_count'], $b['completed_count'], $a['club_name'], (string) $a['club_acp_code']]
				<=> [$a['upcoming_count'], $a['completed_count'], $b['club_name'], (string) $b['club_acp_code']];
		});

		return $clubs;
	}

	// The $limit soonest upcoming, non-canceled, non-hidden events across
	// all clubs, ordered by start instant.
	public static function nextUpcoming($events, \DateTimeInterface $now, $limit = 5)
	{
		$upcoming = array_values(array_filter(self::visible($events), function ($event) use ($now) {
			return !self::isCanceled($event) && self::classify($event, $now) == self::UPCOMING;
		}));
		self::sortByStart($upcoming);

		$list = [];
		foreach (array_slice($upcoming, 0, $limit) as $event) {
			$list[] = [
				'club_name' => $event['club_name'] ?? '',
				'name' => $event['name'],
				'distance' => $event['distance'],
				'sanction' => $event['sanction'],
				'start_text' => self::startText($event),
				'event_code' => self::eventCode($event),
			];
		}
		return $list;
	}
}
