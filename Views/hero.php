<!-- Header -->
<header class="w3-display-container w3-content w3-wide" style="max-width:1500px;" id="home">
  <img class="w3-image" src="/assets/local/images/NightRando2048.png" alt="Randonneuring" width="2048">
  <div class="w3-display-middle w3-margin-top w3-center">
    <h1 class="w3-xlarge w3-text-white"><span class="w3-padding
w3-black w3-opacity-min"><b>Randonneuring</b></span> <span class="w3-hide-small w3-text-light-grey">.org</span></h1>
  </div>
</header>
<?php if (isset($next_events)) : ?>
<div class='w3-card w3-padding w3-margin'>
  <h2>Upcoming Events</h2>
<?php if (count($next_events) == 0) : ?>
  <P>None.</P>
<?php else : ?>
  <table class='w3-table-all'>
<?php foreach ($next_events as $e) : ?>
    <TR>
      <TD><?= esc($e['start_text']) ?></TD>
      <TD><?= esc($e['club_name']) ?></TD>
      <TD><a href='<?= site_url("event_info/" . $e['event_code']) ?>'><?= esc($e['name'] . ' ' . $e['distance']) ?> K</a></TD>
      <TD><?= esc($e['sanction']) ?></TD>
    </TR>
<?php endforeach; ?>
  </table>
<?php endif; ?>
  <P><a href='<?= site_url("all_events") ?>'>All upcoming and past events</a></P>
</div>
<?php endif; ?>
