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
?>
<div class='w3-container w3-padding'>
    <h1>All Upcoming and Past Events</h1>
<?php if (count($clubs) == 0) : ?>
    <P>None.</P>
<?php endif; ?>
<?php foreach ($clubs as $club) : ?>
    <div class='w3-card w3-padding w3-margin' style='clear: right;'>
        <h2><a href='<?= site_url("regional_events/" . $club['club_acp_code']) ?>'><?= esc($club['club_name']) ?></a></h2>
        <P><?= $club['upcoming_count'] ?> upcoming, <?= $club['completed_count'] ?> completed</P>
<?php if ($club['underway_events_table'] !== null) : ?>
        <h3>Events Underway</h3>
        <div class='w3-container w3-padding'>
            <?= $club['underway_events_table'] ?>
        </div>
<?php endif; ?>
        <h3>Upcoming Events</h3>
        <div class='w3-container w3-padding'>
            <?= ($club['future_events_table'] !== null) ? $club['future_events_table'] : "<P>None.</P>" ?>
        </div>
        <h3>Past Events</h3>
        <div class='w3-container w3-padding'>
            <?= ($club['past_events_table'] !== null) ? $club['past_events_table'] : "<P>None.</P>" ?>
        </div>
    </div>
<?php endforeach; ?>
</div>
