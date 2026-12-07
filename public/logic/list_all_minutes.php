<div class="minutes">
<h1 class="minutes_doc">Recent Minutes</h1>

<div class="info">
<?php
	$Cmty = new Committee();

	$sort = '';
    if (isset($_GET['sort']) && 
		(($_GET['sort'] == 'date') || ($_GET['sort'] == 'committee'))) {
		$sort = $_GET['sort'];
	}

	require_once __DIR__ . '/utils.php';
	$mysql_api = get_mysql_api();

	$sql_count = <<<EOSQL
select count(*) as count from minutes, committees where committees.cid=minutes.cid
EOSQL;
	$count_array = $mysql_api->get($sql_count);

	$sql = <<<EOSQL
		SELECT minutes.m_id, minutes.cid, minutes.notes, 
				minutes.date, committees.cmty, committees.parent 
			FROM minutes, committees where committees.cid=minutes.cid
			ORDER by minutes.date desc, minutes.m_id desc
			LIMIT 25
EOSQL;

	$All = $mysql_api->get($sql);

	if ( !sizeof( $All ))
	{ echo '<p class="highlight">No minutes found.</p>' . "\n"; }
	else
	{
		if ( sizeof( $All ))
		{
			echo <<<EOHTML
			<p>Total Minutes: {$count_array[0]['count']}</p>
			<table class="listing">
			<tr>
				<th>Committee</th>
				<th>Date</th>
				<th>Special Notes</th>
			</tr>
EOHTML;

			foreach( $All as $num=>$Item )
			{
				$Cmty->setId($Item['cid']);
				$name = $Cmty->getName();

				$notes = stripslashes( $Item['notes'] );
				echo <<<EOHTML
					<tr>
						<td>{$name}</td>
						<td class="date"><a href="?id=minutes&num={$Item['m_id']}">{$Item['date']}</a></td>
						<td>{$notes}</td>
					</tr>
EOHTML;
			}
			echo '</table>';
		}
	}
?>
</div>
</div>

<p>As of: <?php echo date( 'r' ); ?></p>
