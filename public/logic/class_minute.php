<?php

require_once 'lib_boa.php';

/**
 * Minutes
 */
class Minutes extends BOADoc {
	public $doc_type = 'minutes';
	public $id = 0;
	public $notes = '';
	public $agenda = '';
	public $content = '';
	public $cid = 0;
	public $Date;
	public $search_points = 0;
	public $found = '';

	public $mysql_link;

	/**
	 * Create a new Minutes document
	 *
	 * m_id - minutes ID
	 * notes - notes section
	 * agenda - agenda section
	 * content - main content of the document
	 * cid - committee ID
	 * date - a MyDate object
	 */
	public function __construct($m_id='', $notes='', $agenda='',
		$content='', $cid='', $date='' ) {

		parent::__construct();

		$this->id = intval($m_id);
		$this->notes = convert_to_ascii($notes);
		$this->agenda = convert_to_ascii($agenda);
		$this->content = convert_to_ascii($content);
		$this->cid = intval($cid);
		$this->cmty->setId(intval($cid));

		$this->Date = new MyDate();
		if (!empty($date)) {
			$this->Date->setDate($date);
		}

		if (!empty($m_id) && empty($content) && empty($cid) && empty($date)) {
			$this->loadById($m_id);
		}

		$mysql_api = get_mysql_api();
		$this->mysql_link = $mysql_api->getLink();
	}

	/**
	 * Load a Minutes instance by ID.
	 */
	public function loadById( $id='' )
	{
		$min_id = $id;
		if ($id == '') {
			$min_id = $this->id;
		}

		// don't try to load an invalid ID
		if (!is_int($min_id) || ($min_id == 0)) {
			return;
		}

		$HDUP = get_hdup();
		$entryDate = new MyDate( );

		$sql = 'select committees.cmty, minutes.* from minutes, '.
			"committees where m_id={$min_id} and committees.cid=minutes.cid";
		$this->init_mysql_api();
		$Min = $this->mysql_api->get($sql, NULL, FALSE);

		if ( empty( $Min )) {
			return;
		}
		$entryDate->setDate( $Min[0]['date'] );

		$this->__construct(
			intval($Min[0]['m_id']),
			strval($Min[0]['notes']), 
			strval($Min[0]['agenda']),
			strval($Min[0]['content']),
			intval($Min[0]['cid']), 
			$Min[0]['date']
		);
	}

	public function renderSearchDisplay() {
		return $this->display('search');
	}

	/**
	 * Display a Minutes instance.
	 */
	public function display( $type='document' )
	{
		$admin_info = $this->displayAdminActions( );
		$short = '';

		$notes = format_html($this->notes, TRUE);
		$agenda = format_html($this->agenda, TRUE);
		$content = format_html($this->content, TRUE);

		$output = '';
		switch( $type )
		{
			case 'form':
				$output .= <<<EOHTML
				<h2>Special Notes:</h2>
				<input type="text" name="notes" value="{$notes}" size="50">

				<h2>Agenda:</h2>
				<textarea name="agenda" cols="85" rows="10">{$agenda}</textarea>

				<h2>Content:</h2>
				<textarea name="content" cols="85" rows="35">{$content}</textarea>
EOHTML;

				break;

			case 'compact':
				$output .= "<tr>\n" .
					"\t<td>" . $this->cmty->getName() . "</td>\n" .
					"\t<td>" . '<a href="?id=minutes&num=' . $this->id . '">' .
						$this->Date->toString( ) . "</a></td>\n" . 
					"\t<td>" . $notes . "</td>\n";
					"</tr>\n";
				break;

			case 'search':
				if ( !empty( $this->found )) {
					$short = '<p class="short">FOUND:' . $this->found . "</p>\n";
				}
				// fall through to next step

			case 'summary':
				if ($short === '') {
					$short = $notes . ' ' . $agenda;
				}
				if ($short === '') {
					$truncated = substr($this->content, 0, SUB_SUMMARY_LENGTH) . '...';
					$short .= format_html($truncated);
				}

				$date_string = $this->Date->toString();
				$date_parts = formatDateParts($date_string);
				$cmty = $this->cmty->getName();
				$output .= <<<EOHTML
<div class="minutes_entry">
    <div class="entry_date">
        <div class="year">{$date_parts['year']}</div>
        <div class="month_day">{$date_parts['month']} {$date_parts['day']}</div>
    </div>

    <div class="entry_content">
        <div class="entry_title">
            <a href="?id=minutes&amp;num={$this->id}">{$cmty} Committee Minutes</a>
        </div>

        <div class="item_topic">
            <div class="minutes_summary">
				{$short}
            </div>
        </div>
    </div>
</div>
EOHTML;
				break;

			case 'document':
				$date = $this->Date->toString();
				$date_parts = formatDateParts($date);
				$cmty_name = $this->cmty->getName();

				$doc_parts= '';
				if ( !empty( $notes )) {
					$notes = nl2br($notes);
					$doc_parts .= "<h2>Special Notes:</h2>\n${notes}\n";
				}
				if ( !empty( $agenda )) {
					$agenda = nl2br($agenda);
					$doc_parts .= "<h2>Agenda:</h2>\n{$agenda}\n";
				}
				if ( !empty( $content )) {
					$content = nl2br($content);
					$doc_parts .= "<h2>Content:</h2>\n{$content}\n";
				}

				$output .= <<<EOHTML
				<div class="minutes">
					<h1 class="minutes_doc">{$cmty_name} Committee Minutes</h1>
					<div class="meta">{$date_parts['year']} {$date_parts['month']}
						{$date_parts['day']}</div>
						<div class="info">{$admin_info}</div>
					</div>
					{$doc_parts}
				</div>
EOHTML;
				break;
		}

		return $output;
	}

	/**
	 * Display the links for and admin user per each minutes document.
	 */
	public function displayAdminActions( )
	{
		if (!is_authenticated() || ($_SESSION['boa_username'] != 'admin')) {
			return '';
		}

		return <<<EOHTML
			<div class="admin_actions">
				<a href="?id=admin&amp;doctype=minutes&amp;num={$this->id}">✐ edit</a>
				<a href="?id=admin&amp;doctype=minutes&amp;delete={$this->id}">✖ delete</a>
			</div>
EOHTML;
	}

	/**
	 * Save a minutes entry.
	 * @return boolean whether the save was successful or not
	 */
	public function save( $update=false ) {
		if (!is_authenticated() || ($_SESSION['boa_username'] != 'admin')) {
			return FALSE;
		}

		$HDUP = get_hdup();
		$success = 0;
		if ( $this->id == 0 ) {
			$this->id = '';
		}

		# check for required items
		if ( empty( $this->content )) {
			echo <<<EOHTML
				<div class="error">Missing content! 
					<a href="javascript:history.go(-1)">Back</a></div>
EOHTML;
			return FALSE;
		}

		$this->init_mysql_api();
		# if an update then keep the id
		if (( $update ) && ( is_int( $this->id ))) {
			$Info = [
				'notes="' . mysqli_real_escape_string($this->mysql_link, $this->notes) . '"',
				'agenda="' . mysqli_real_escape_string($this->mysql_link, $this->agenda) . '"',
				'content="' . mysqli_real_escape_string($this->mysql_link, $this->content) . '"',
				'cid="' . intval( $this->cid ) . '"',
				'date="' . $this->Date->toString( ) . '"'
			];

			$new_vals = implode(' , ', $Info);
			$sql = "UPDATE minutes SET {$new_vals} WHERE m_id={$this->id}";
			$success = $this->mysql_api->query($sql);
		}
		# otherwise, treat this as a new entry
		else {
			$Info = [
				'NULL',
				"'" . mysqli_real_escape_string($this->mysql_link, $this->notes) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->agenda) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->content). "'",
				"'" . intval($this->cid) ."'", 
				"'" . $this->Date->toString() . "'"
			];
			$values = join(', ', $Info);
			$sql = <<<EOSQL
INSERT INTO minutes VALUES({$values});
EOSQL;
			$success = $this->mysql_api->query($sql);
		}

		if ( !$success ) {
			echo "Save didn't work\n";
			return FALSE;
		}

		if ( !is_int( $this->id )) {
			$sql = 'select max( m_id ) as max from minutes';
			$Max = $this->mysql_api->get($sql);
			$this->id = $Max[0]['max'];
		}

		// display success message
		echo <<<EOHTML
		<p>Saved!</p>
		<p><a href="?id=minutes&num={$this->id}">Minutes {$this->id}</a></p>
EOHTML;

		echo <<<EOHTML
			<script type="text/javascript">
				window.location = "{$_SERVER['SCRIPT_NAME']}?id=minutes&num={$this->id}";
			</script>
EOHTML;

		return TRUE;
	}

	/**
	 * Delete a minutes entry.
	 * @return boolean whether the delete was successful or not
	 */
	public function delete( $confirm )
	{
		if (!is_authenticated() || ($_SESSION['boa_username'] != 'admin')) {
			return FALSE;
		}

		$HDUP = get_hdup();

		if (!$confirm) {
			$date_string = $this->Date->toString( );
			$cmty_name = $this->cmty->getName();
			echo <<<EOHTML
			<h1>Are you sure you want to delete these minutes?</h1>
			<p class="minutes_doc">{$cmty_name}: {$date_string}</p>
			<div class="admin_actions">
				<a href="?id=admin&amp;doctype=minutes&amp;delete={$this->id}&confirm_del=1"
					class="button_link">confirm delete</a>
			</div>
EOHTML;
			return TRUE;
		}

		$sql = "DELETE FROM minutes WHERE m_id={$this->id}";
		$this->init_mysql_api();
		$success = $this->mysql_api->query($sql);
		if ( $success ) {
			echo "<p>Item deleted\n";
			return TRUE;
		}

		echo '<div class="error">Error: Item was not deleted</div>' . "\n";
		return FALSE;
	}
}

?>
