<?php

require_once __DIR__ . '/lib_boa.php';
require_once dirname(__DIR__) . '/constants.php';

/**
 * Agreements
 */
class Agreement extends BOADoc
{
	public $doc_type = 'agreement';
	public $id = null;
	public $title = '';
	public $summary = '';
	public $full = '';
	public $background = '';
	public $comments = '';
	public $processnotes = '';
	public $cid = null;
	public $Date;
	public $expired;
	public $search_points = 0;
	public $found = '';
	public $world_public = FALSE;
	public $found_summary = FALSE;
	public $tags = [];

	public $diff_comments;
	public $previous_versions;
	public $diff_context = 5;

	public $mysql_link;

	private $load_failed = FALSE;

	// agreement id, version
	public $filename_format = '/tmp/book_of_agreements_%s_%s';

	protected $avoid_words = [
		'agreement',
		'approval',
		'policy',
		'policies',
		'proposal',
		'proposed'
	];

	# agreement
	public function __construct() {
		parent::__construct();
		$this->Date = new MyDate();

		$mysql_api = get_mysql_api();
		$this->mysql_link = $mysql_api->getLink();

		$this->processRequest();
	}

	/**
	 * Process agreement input from the POST.
	 */
	public function processRequest() {
		if (isset($_REQUEST['num'])) {
			$this->id = intval($_REQUEST['num']);

			if ($this->id != 0) {
				$this->load_failed = $this->id < 0 || $this->loadById() === FALSE;
			}
		}

		if (isset($_POST['diff_comments'])) {
			$this->init_mysql_api();
			$this->diff_comments = mysqli_real_escape_string($this->mysql_link,
				$_POST['diff_comments']);
		}
	}

	/**
	 * Set the content of this agreement entry directly.
	 */
	public function setContent($title='', $summary='', $full='',
		$background='', $comments='', $processnotes='',
		$committee_id='', $date_obj='', $expired='', $is_public=false ) {

		$this->title = convert_to_ascii($title);
		$this->summary = convert_to_ascii($summary);
		$this->full = convert_to_ascii($this->normalizeNewlines($full));
		$this->background = convert_to_ascii($background);
		$this->comments = convert_to_ascii($comments);
		$this->processnotes = convert_to_ascii($processnotes);

		$this->cid = $committee_id;
		$this->expired = $expired;
		$this->world_public = (bool)$is_public;

		if ( !is_object( $date_obj )) {
			$this->Date = new MyDate( );
			if (is_string($date_obj)) {
				$this->Date->setDate($date_obj);
			}
		}
		else {
			$this->Date = $date_obj;
		}

		if ($committee_id != '') {
			$this->cmty->setId($committee_id);
		}
	}

	public function setTags($tags) {
		if (empty($tags)) {
			return;
		}

		if (is_string($tags)) {
			$tags = explode(', ', $tags);
		}
		$this->tags = $tags;
	}

	/**
	 * Load an Agreement entry from the database by ID.
	 */
	public function loadById( ) {
		if (!is_numeric($this->id)) {
			error_log("loadById was called with an invalid ID: {$this->id}");
			exit;
		}

		$HDUP = get_hdup();
		$entryDate = new MyDate( );

		$pub_constraint = '';
		if (!is_authenticated()) {
			$pub_constraint = ' AND a.world_public=1';
		}

		$sql = <<<EOSQL
			SELECT c.cmty, a.*,
			  GROUP_CONCAT(DISTINCT t.tag ORDER BY t.tag SEPARATOR ', ') AS tags
			FROM agreements a
			JOIN committees c ON c.cid = a.cid
			LEFT JOIN tags_to_agreements tta ON tta.agreement_id = a.id
			LEFT JOIN tags t ON t.id = tta.tag_id
			WHERE a.id = {$this->id}{$pub_constraint}
			GROUP BY a.id;
EOSQL;

		$this->init_mysql_api();
		$data = $this->mysql_api->get($sql, NULL, FALSE);
		if ( empty( $data )) {
			if (!is_authenticated()) {
				if (attempt_login()) {
					#!# run the query again, without the constraint
					$sql = str_replace($pub_constraint, '', $sql);
					$data = $this->mysql_api->get($sql);
				}
				else {
					return FALSE;
				}
			}
		}

		# if still empty... then punt
		if ( empty( $data )) {
			return FALSE;
		}

		$data = array_pop($data);

		$entryDate->setDate( $data['date'] );
		$this->setContent(
			$data['title'],
			$data['summary'],
			$data['full'],
			$data['background'],
			$data['comments'],
			$data['processnotes'],
			$data['cid'],
			$entryDate,
			$data['expired'],
			$data['world_public']
		);
		$this->setTags($data['tags']);
	}

	/**
	 * Validate the content for this agreement.
	 *
	 * @return array, Empty if valid. Populated with the keys of the required
	 * elements which aren't valid.
	 */
	public function validateFields($title, $full, $diff_comments, $id)
	{
		$errs = [];
		$found = [];

		foreach ($this->avoid_words as $avoid) {
			if (stripos($title, $avoid) !== FALSE) {
				$found[] = $avoid;
			}
		}
		if (empty(trim($title)) || !empty($found)) {
			$errs[] = 'title';
		}

		if (empty(trim($full))) {
			$errs[] = 'full';
		}

		// if editing and no comments
		if ($id && empty(trim($diff_comments))) {
			$errs[] = 'Empty diff comments';
		}

		return $errs;
	}

	/**
	 * This function passes in the object state into the method.
	 */
	public function validateInput() {
		return $this->validateFields($this->title, $this->full,
			$this->diff_comments, $this->id);
	}

	public function actionChoices( )
	{
		$errs = $this->validateInput();
		if (!empty($errs)) {
			return NULL;
		}

		$exp = ( $this->expired == 1 ) ? ' checked="checked"' : '';

		# special options go here
		echo <<<EOHTML
			<p>
				This agreement has expired: 
				<input type="checkbox" name="expired" {$exp}>
			</p>
EOHTML;
	}

	/**
	 * Get a plain-text version of the document in order to generate a diff.
	 *
	 * @return string, the plain-text document.
	 */
	public function getTextVersion() {
		$date = $this->Date->toString( );
		$cmty_name = $this->cmty->getName();

		$xx = str_repeat('=', 60) . "\n";

		$out = '';
		if ( !empty( $this->summary )) {
			$out .= "\nSummary:\n{$xx}" .
				wordwrap($this->summary, 80, "\n") . "\n";
		}
		if ( !empty( $this->background )) {
			$out .= "\nBackground:\n{$xx}" . 
				wordwrap($this->background, 80, "\n") . "\n";
		}
		if ( !empty( $this->full )) {
			$out .= "\nProposal:\n{$xx}" . 
				wordwrap($this->full, 80, "\n") . "\n";
		}
		if ( !empty( $this->comments )) {
			$out .= "\nComments:\n{$xx}" . 
				wordwrap($this->comments, 80, "\n") . "\n";
		}
		if ( !empty( $this->processnotes )) {
			$out .= "\nProcess Comments:\n{$xx}" .
				wordwrap($this->processnotes, 80, "\n") . "\n";
		}

		return <<<EOTXT
Title: {$this->title}
Committee: {$cmty_name}
Date: {$date}
{$out}

EOTXT;
	}

	/**
	 * Render a list of tags.
	 */
	public function renderTags() {
		return render_tags($this->tags);
	}

	private function getFormattedFields($for_form=false)
	{
		return [
			'title' => format_html($this->title, $for_form),
			'summary' => format_html($this->summary, $for_form),
			'full' => format_html($this->full, $for_form),
			'background' => format_html($this->background, $for_form),
			'comments' => format_html($this->comments, $for_form),
			'processnotes' => format_html($this->processnotes, $for_form),
		];
	}

	private function renderExpiredNotice()
	{
		return $this->expired ? 
			'<p class="expired">Agreement Expired</p>' : '';
	}

	/**
	 * Render the form for editing.
	 * @param[in] array errors the list of errors to display
	 * @return string HTML to display
	 */
	public function renderFormDisplay(array $errors=[])
	{
		if (!is_authenticated() || $_SESSION['boa_username'] != 'admin') {
			attempt_login();
		}

		$fields = $this->getFormattedFields(true);
		$num = $this->getId();
		$action = ($num <= 0) ? 'Add' : 'Edit';
		$controls = $this->renderFormControls();
		$diff_comments = $this->renderDiffCommentsField($errors);
		$css_title = in_array('title', $errors) ? ' class="err"' : '';
		$css_full = in_array('full', $errors) ? ' class="err"' : '';

		$num = $this->getId();
		$update_string = ( $num <= 0 ) ? '' :
			'<input type="hidden" name="update" value="1">';

		$Cmtys = getAllCommittees();
		$SubCmtys = getSubCommitteesList();
		$controls = $this->Date->selectDate(TRUE) .
			$this->cmty->getSelectCommittee() .
			$this->actionChoices();

		$pub = ( $this->world_public ) ? ' checked="checked"' : '';
		$exp = ($this->expired) ? ' checked' : '';

		$action = ($num == '') ? 'Add' : 'Edit';
		$avoid_words = implode(', ', $this->avoid_words);

		return <<<EOHTML
		<h1>{$action} Agreement</h1>
		<form action="?id=admin" method="post">
		<input type="hidden" name="doctype" value="agreement">
		<input type="hidden" name="admin_post" value="1">
		<input type="hidden" name="num" value="{$num}">
		{$update_string}

		<label{$css_title}>
			<span>Title: *</span>
			<input type="text" name="title" value="{$fields['title']}" size="70">
			<p>Do not include the following words in the title: {$avoid_words}</p>
		</label>

		{$controls}

		<label>
			Make this agreement public to the world:
			<input type="checkbox" name="world_public" {$pub}>
		</label>

		<label>
			Mark this agreement as expired:
			<input type="checkbox" name="expired"{$exp}>
		</label>

		<label>
			<span>Summary:</span>
			<textarea name="summary" cols="85" rows="3">{$fields['summary']}</textarea>
		</label>

		<label>
			<span>Background:</span>
			<textarea name="background" cols="85" 
				rows="7">{$fields['background']}</textarea>
		</label>

		<label{$css_full}>
			<span>Proposal: *</span>
			<textarea name="full" cols="85" rows="30">{$fields['full']}</textarea>
		</label>

		{$diff_comments}

		<label>
			<span>Comments:</span>
			<textarea name="comments" cols="85" rows="5">{$fields['comments']}</textarea>
		</label>

		<label>
			<span>Process Notes:</span>
			<textarea name="processnotes" cols="85" 
				rows="3">{$fields['processnotes']}</textarea>
		</label>

		<div><button type="submit" name="save">Save changes</button></div>
		</form>
EOHTML;
	}

	private function renderFormControls()
	{
		return $this->Date->selectDate(TRUE) .
			$this->cmty->getSelectCommittee() .
			$this->actionChoices();
	}

	private function renderDiffCommentsField(array $errors=[])
	{
		if ($this->id == 0) {
			return '';
		}

		$css = in_array('diff_comments', $errors) ? ' class="err"' : '';

		return <<<EOHTML
	<label{$css}>
		<span>Diff comments: *</span>
		<input type="text" name="diff_comments" value="" size="70">
	</label>
EOHTML;
	}

	private function renderDocumentSection($title, $content)
	{
		return empty($content) ? '' : "<h3>{$title}:</h3>\n{$content}\n";
	}

	private function renderDocumentContent()
	{
		$fields = $this->getFormattedFields();
		$content = $this->renderDocumentSection('Summary', $fields['summary']);
		$content .= $this->renderTags();
		$content .= $this->renderDocumentSection('Background', $fields['background']);
		$content .= $this->renderDocumentSection('Proposal', $fields['full']);
		$content .= $this->renderDocumentSection('Comments', $fields['comments']);
		$content .= $this->renderDocumentSection('Process Comments',
			$fields['processnotes']);
		return $content;
	}


	private function renderSearchSummary()
	{
		$summary = format_html($this->summary);
		$full = format_html($this->full);

		if (!empty($this->found)) {
			$short = '<p class="short">' . $this->found . "</p>\n";

			if (!$this->found_summary) {
				$short .= "<p>SUMMARY: $summary</p>\n";
			}

			return $short;
		}

		return !empty($summary)
			? $summary
			: substr($full, 0, SUB_SUMMARY_LENGTH) . '...';
	}

	public function renderSearchDisplay()
	{
		$date = $this->Date->toString();
		$date_parts = formatDateParts($date);
		$cmty_name = $this->cmty->getName();
		$condition = $this->renderExpiredNotice();
		$short = $this->renderSearchSummary();
		$tags_html = $this->renderTags();
		$title = format_html($this->title);

		return <<<EOHTML
<div class="agreement_entry">
    <div class="entry_date">
        <div class="year">{$date_parts['year']}</div>
        <div class="month_day">{$date_parts['month']} {$date_parts['day']}</div>
    </div>

    <div class="entry_content">
        <div class="entry_title">
            <a href="?id=agreement&amp;num={$this->id}">{$title}</a>
        </div>

        <div class="item_topic">
            <div class="meta">{$cmty_name}</div>
            <div>{$short}</div>
			{$tags_html}
        </div>
    </div>
</div>
EOHTML;
	}

	/**
	 * Render to HTML a brief listing of recently occured minutes.
	 */
	public function getRelatedMinutes() {
		// punt if not logged in...
		if (!array_key_exists('boa_username', $_SESSION) ||
			!$_SESSION['boa_username']) {
			return '';
		}

		$cur_date = $this->Date->toString();
		$start_date = $this->Date->getBefore(ADJACENT_MINUTES_DAYS);
		$sql = <<<EOSQL
SELECT m_id, date, notes
	FROM minutes
	WHERE date<='{$cur_date}' AND date>'{$start_date}' AND cid=14
	ORDER BY date asc;
EOSQL;

		$this->init_mysql_api();
		$data = $this->mysql_api->get($sql);
		$out = '';
		foreach($data as $m) {
			$out .= <<<EOHTML
				<li>
					<a href="?id=minutes&num={$m['m_id']}">{$m['date']}</a>
					{$m['notes']}
				</li>
EOHTML;
		}

		if ($out == '') {
			return '';
		}

		$num_days = ADJACENT_MINUTES_DAYS;
		return <<<EOHTML
			<div class="related_minutes">
				<span class="header">Minutes from previous {$num_days} days:</span>
				<ul>{$out}</ul>
			</div>
EOHTML;
	}

	/**
	 * Load the previous agreement version info from the database.
	 */
	public function loadPreviousVersions() {
		if (is_null($this->id)) {
			return FALSE;
		}

		$sql = <<<EOSQL
			SELECT agr_version_num, updated_date, diff_comment
				FROM agreements_versions
				WHERE agr_id={$this->id}
				ORDER BY agr_version_num desc;
EOSQL;
		$this->init_mysql_api();
		$this->previous_versions = $this->mysql_api->get($sql);
	}

	/**
	 * If this agreement has previous versions, then display them.
	 * @return string html to be displayed. If no previous versions, then
	 *     return empty string.
	 */
	public function displayPreviousVersions() {
		if (!is_authenticated()) {
			return '';
		}

		$this->loadPreviousVersions();
		if (empty($this->previous_versions)) {
			return '';
		}

		$out = '';
		foreach($this->previous_versions as $entry) {
			$out .= <<<EOHTML
				<tr>
					<td>{$entry['agr_version_num']}</td>
					<td>
						<a href="?id=previous_version&agr_id={$this->id}&prev_id={$entry['agr_version_num']}">
							view diff</a>
					</td>
					<td>{$entry['diff_comment']}</td>
					<td>{$entry['updated_date']}</td>
				</tr>
EOHTML;
		}

		$num_diffs = count($this->previous_versions);
		return <<<EOHTML
			<div id="versions_block">
				<div id="versions_reveal" class="toggle-content is-visible">
					<div>
						<button class="show toggle secondary">▸ show {$num_diffs} previous versions</button>
					</div>
				</div>
				<div id="previous_versions" class="toggle-content">
					<div>
						<button class="hide toggle secondary">▾ hide {$num_diffs} previous versions</button>
					</div>
					<div class="info">
						<p>
						This list shows the obsolete versions of this
						agreement, which we keep for historical purposes.
						</p>

						<p>
						The date on the right is the date the old version was
						superceded by a new agreement.
						</p>

						<table>
							<tr>
								<th>version</th>
								<th></th>
								<th>diff comment</th>
								<th>obsoleted date</th>
							</tr>
							{$out}
						</table>
					</div>
				</div>
			</div>
EOHTML;
	}

	/**
	 * Render the admin links
	 * @return string html to be displayed
	 */
	public function renderAdminActions( )
	{
		if (!is_authenticated() || $_SESSION['boa_username'] != 'admin') {
			return '';
		}

		return <<<EOHTML
			<div class="admin_actions">
				<a href="?id=admin&amp;doctype=agreement&amp;num={$this->id}"
					class="button_link">✐ edit</a>
				<a href="?id=admin&amp;doctype=agreement&amp;delete={$this->id}"
					class="button_link">✖ delete</a>
			</div>
EOHTML;
	}

	/**
	 * Save this agreement.
	 * @param[in] update boolean (default false). If TRUE, then update an
	 *     existing document. Otherwise, create a new one.
	 * @return boolean. If true, then the save was successful.
	 */
	public function save($update=FALSE) {
		if (!is_authenticated() || $_SESSION['boa_username'] != 'admin') {
			return FALSE;
		}

		$HDUP = get_hdup();
		$success = 0;
		if ( $this->id == 0 ) {
			$this->id = '';
		}

		$errs = $this->validateInput();

		# punt if lacking required items
		if (!empty($errs)) {
			$err_keys = implode(', ', $errs);
			echo <<<EOHTML
				<div class="error">Validation error! {$err_keys}</div>
EOHTML;
			echo $this->renderFormDisplay($errs);

			return FALSE;
		}

		$this->init_mysql_api();
		$type = '';
		$content = NULL;
		if (( $update ) && ( is_numeric( $this->id ))) {
			#!#
			// this is updating an existing document
			$this->updateRevision();
			$type = 'updated';

			$Info = array(
				'title="' . mysqli_real_escape_string($this->mysql_link, $this->title) . '"',
				'summary="' . mysqli_real_escape_string($this->mysql_link, $this->summary) . '"',
				'full="' . mysqli_real_escape_string($this->mysql_link, $this->full) . '"',
				'background="' . mysqli_real_escape_string($this->mysql_link, $this->background) . '"',
				'comments="' . mysqli_real_escape_string($this->mysql_link, $this->comments) . '"',
				'processnotes="' . mysqli_real_escape_string($this->mysql_link, $this->processnotes) . '"',
				'cid="' . intval($this->cid) . '"',
				'date="' . $this->Date->toString( ) . '"',
				'expired="' . intval( $this->expired ) . '"',
				'world_public=' . (( $this->world_public ) ? 1 : 0 )
			);
			$new_vals = implode(' , ', $Info);
			$sql = "UPDATE agreements SET {$new_vals} WHERE id={$this->id}";
			$success = $this->mysql_api->query($sql);

			$sql = <<<EOSQL
				SELECT agr_version_num from agreements_versions
					WHERE agr_id={$this->id}
					ORDER BY agr_version_num desc LIMIT 1;
EOSQL;
			$info = $this->mysql_api->get($sql, 'agr_version_num');
			$first = array_pop($info);
			$content = $this->getDiff($first['agr_version_num'], FALSE);
		}
		else {
			$type = 'new';
			// this is a new document
			$Info = [
				'NULL', // id
				"'" . mysqli_real_escape_string($this->mysql_link, $this->title) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->summary) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->full) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->background) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->comments) . "'",
				"'" . mysqli_real_escape_string($this->mysql_link, $this->processnotes) . "'",
				"'" . intval( $this->cid ) . "'",
				"'" . $this->Date->toString( ) . "'",
				"'" . intval( $this->expired ) . "'",
				"'" . (( $this->world_public ) ? 1 : 0 ) . "'"
			];
			$values = join(', ', $Info);
			$sql = <<<EOSQL
INSERT INTO agreements VALUES({$values});
EOSQL;
			$success = $this->mysql_api->query($sql);

			# grab the newly inserted document's ID number
			if ( !is_int( $this->id )) {
				$sql = 'select max( id ) as max from agreements';
				$Max = $this->mysql_api->get($sql);
				$this->id = $Max[0]['max'];
			}
		}

        if ( !$success ) {
			echo "Save didn't work\n";
			return FALSE;
		}

		// display success message
		echo <<<EOHTML
		<p>Saved!</p>
		<p><a href="?id=agreement&num={$this->id}">{$this->title}</a></p>
EOHTML;

		$this->sendEmail($type, $content);
		return TRUE;
	}

	/**
	 * Send email notice of a new or updated agreement.
	 * @param[in] type string ('new' or 'updated').
	 * @param[in] content string. If not null, then contains info to display
	 *     instead of the message body content.
	 */
	public function sendEmail($type, $content) {
		$content = is_null($content) ? $this->full : $content;

		$diff = ($this->diff_comments == '') ? '' :
			'Diff comments: ' .  $this->diff_comments;

		$msg = <<<EOHTML
{$type} agreement http://{$_SERVER['SERVER_NAME']}{$_SERVER['SCRIPT_NAME']}?id=agreement&num={$this->id}

Title: {$this->title}
Summary: {$this->summary}
{$diff}

Agreement:
----------------
{$content}
EOHTML;
		$msg = format_email($msg);

		// send audit-trail email
		// to, subject, message, addl headers
		$reply_to = strlen(REPLYTO) ? "\r\nReply-To: " . REPLYTO : '';
		$ret = mail(
			AUDIT_CONTACT,
			"{$_SERVER['SERVER_NAME']} BOA: {$type} {$this->title}",
			$msg,
			'From: Book of Agreements <' . FROM_ADDRESS . '>' . $reply_to
		);

		if (!$ret) {
			echo '<p class="error">Could not send mail</p>' . "\n";
			return FALSE;
		}

		echo <<<EOHTML
			<script type="text/javascript">
				window.location = "{$_SERVER['SCRIPT_NAME']}?id=agreement&num={$this->id}";
			</script>
EOHTML;
		return TRUE;
	}

	/**
	 * On update, save the previous version of this document into a separate
	 * table for auditing purposes.
	 *
	 * @return boolean If TRUE, then the update save was successful.
	 */
	public function updateRevision() {
		// first, find out if there are previous "old" versions of this
		// agreement, and grab the latest sub-ID.
		$sql = <<<EOSQL
			SELECT agr_version_num
				FROM agreements_versions
				WHERE agr_id={$this->id}
					ORDER BY agr_version_num DESC limit 1;
EOSQL;

		$this->init_mysql_api();
		$prev_sub_id_info = $this->mysql_api->get($sql, 'agr_version_num');
		$cur_sub_id = empty($prev_sub_id_info) ? 1 :
			array_shift(array_keys($prev_sub_id_info)) + 1;

		$sql = <<<EOSQL
			INSERT INTO agreements_versions
				SELECT '', NOW(), {$cur_sub_id}, '{$this->diff_comments}',
					agreements.* from agreements
				WHERE id={$this->id};
EOSQL;
		return (!is_null($this->mysql_api->query($sql)));
	}

	/**
	 * Delete the current agreement.
	 */
	public function delete( ) {
		$Cmtys = getAllCommittees();
		$HDUP = get_hdup();

		if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
			$this->setId($_GET['delete']);
		} 

		if (!isset($_GET['confirm_del'])) { 
			$date = $this->Date->toString( );
			$title = format_html( $this->title, true );
			echo <<<EOHTML
				<div class="agreement">
					<h2>Are you sure you want to delete this entry?</h2>
					<h1 class="agreement_doc">{$title} agreement: {$date}</h1>
				</div>

				<form action="?" method="get">
				<input type="hidden" name="id" value="admin">
				<input type="hidden" name="doctype" value="agreement">
				<input type="hidden" name="delete" value="{$this->id}">
				<div align="right">
					<a href="?id=admin&amp;doctype=agreement&amp;delete={$this->id}&amp;confirm_del=1">
						confirm delete</a>
				</div>
				</form>
EOHTML;
			return FALSE;
		}

		$sql = "DELETE FROM agreements WHERE id={$this->id}";
		$this->init_mysql_api();
		$success = $this->mysql_api->query($sql);
		if ( !$success ) {
			echo '<div class="error">Error: Item was not deleted</div>' . "\n";
			return FALSE;
		}

		// also delete any related previous versions
		$sql = "DELETE FROM agreements_versions WHERE agr_id={$this->id}";
		$success = $this->mysql_api->query($sql);
		if ( !$success ) {
			echo <<<EOHTML
				<div class="error">Error: Prior versions were not deleted</div>
EOHTML;
			return FALSE;
		}

		echo "<p>Item deleted</p>\n";
		return TRUE;
	}

	/**
	 * Get the the diff text.
	 *
	 * @param[in] version int, the previous version of the document to
	 *     use as a starting point to generate the diff.
	 * @return string, HTML displaying the diff betweeen the versions.
	 */
	public function getDiff($version, $use_html=TRUE) {
		$prev_agreement = TRUE;
		list($older_filename, $prev_agreement) = 
			$this->loadDocByVersion($version, $prev_agreement);
		list($newer_filename) = $this->loadDocByVersion($version + 1);

		if (!file_exists($older_filename) || !file_exists($newer_filename)) {
			return;
		}

		$diff = shell_exec("diff --unified={$this->diff_context} -b ".
			"{$older_filename} {$newer_filename}");

		if (empty($diff)) {
			$msg = 'There was no difference found between these file versions.';

			if (!$use_html) {
				return $msg;
			}

			return "<div>{$msg}</div>\n";
		}

		$lines = explode("\n", $diff);
		$lines_copy = array();
		foreach($lines as $index=>$ind) {
			$l = $ind;
			if ((strpos($l, '---') === 0) ||
				(strpos($l, '+++') === 0)) {
				unset($lines[$index]);
				continue;
			}
			$l = trim($l);
			$l = $this->normalizeNewlines($l);
			$l = wordwrap($l, 90);

			if (!$use_html) {
				continue;
			}

			if (strpos($l, '-') === 0) {
				$l = "<span class=\"diff_removed\">{$l}</span>";
			}
			else if (strpos($l, '+') === 0) {
				$l = "<span class=\"diff_added\">{$l}</span>";
			}
			$lines_copy[] = $l;
		}
		$diff = implode("\n", $lines_copy);

		if (!$use_html) {
			return <<<EOTXT
View diff at: http://{$_SERVER['SERVER_NAME']}{$_SERVER['SCRIPT_NAME']}?id=previous_version&agr_id={$this->id}&prev_id={$version}

{$diff}
EOTXT;
		}

		$out = $this->getDiffSummary($version, $prev_agreement);
		return <<<EOHTML
			{$out}
			<div id="diff">{$diff}</div>
EOHTML;
	}

	/**
	 * Load the document at a specific version and display the summary info.
	 *
	 * @param[in,out] prev_agreement if set to NULL, this is ignored.
	 *     Otherwise, contains the array of key-value pairs defining the
	 *     previous version of the agreement.
	 * @param[in] version int the previous version ID.
	 * @return string The temp filename where the text-version of this document
	 *     has been dumped to.
	 */
	public function loadDocByVersion($version, $prev_agreement=NULL) {
		$sql = <<<EOSQL
			SELECT * from agreements_versions where agr_id={$this->id}
				AND agr_version_num={$version}
EOSQL;
		$this->init_mysql_api();
		$data = $this->mysql_api->get($sql);
		$a = array_pop($data);

		// if this isn't a previous version, but the current one, then simply load
		// the Agreement
		if (empty($a)) {
			$this->loadById();
		}
		else {
			$this->setContent($a['title'], $a['summary'], $a['full'],
				$a['background'], $a['comments'], $a['processnotes'],
				$a['cid'], $a['date'], $a['expired'],
				$a['world_public']);
			$this->setTags($a['tags']);

			if (!is_null($prev_agreement)) {
				$prev_agreement = $a;
			}
		}

		$file = sprintf($this->filename_format, $this->id, $version);
		$this->writeFile($file, $this->getTextVersion());
		return array($file, $prev_agreement);
	}

	/**
	 * Write out a file to disk.
	 * Account for the fact that php4 doesn't have file_put_contents, but
	 * instead requires you to jump through 3 hoops.
	 *
	 * @param[in] file string the filename to write the data to.
	 * @param[in] text string the content to write out to the file.
	 */
	public function writeFile($file, $text) {
		if (file_exists('file_put_contents')) {
			$result = file_put_contents($file, $text);
			return ($result !== FALSE);
		}

		$fp = fopen($file, 'w');
		fwrite($fp, $text);
		fclose($fp);
	}

	/**
	 * Get the summary html for this diff.
	 * @param[in] version int, the number of the previous version diff to
	 *     reference.
	 * @param[in] prev_agreement array of key-value pairs mapping the various
	 *     table column fields to data in the previous agreement.
	 */
	public function getDiffSummary($version, $prev_agreement=NULL) {
		$prev = '';
		if ($version > 1) {
			$prev_ver = $version - 1;
			$prev = <<<EOHTML
				<a href="{$_SERVER['SCRIPT_NAME']}?id=previous_version&agr_id={$this->id}&prev_id={$prev_ver}">
					&larr; previous version ({$prev_ver})</a>
EOHTML;
		}

		return <<<EOHTML
			<h3>Diff summary for 
				"<a href="{$_SERVER['SCRIPT_NAME']}?id=agreement&amp;num={$this->id}&amp;expand_diffs=1">
					{$prev_agreement['title']}</a>":</h3>
			{$prev}
			
			<p>Updated: {$prev_agreement['updated_date']}</p>
			<p>Comment: {$prev_agreement['diff_comment']}</p>
EOHTML;
	}

	private function debug() {
		$info = [
			'doc_type ' => $this->doc_type,
			'id ' => $this->id,
			'title ' => $this->title,
			'summary ' => $this->summary,
			'full ' => $this->full,
			'background ' => $this->background,
			'comments ' => $this->comments,
			'processnotes ' => $this->processnotes,
			'cid ' => $this->cid,
			'Date ' => $this->Date,
			'expired ' => $this->expired,
			'search_points ' => $this->search_points,
			'found ' => $this->found,
			'world_public ' => $this->world_public,
			'found_summary ' => $this->found_summary,
			'diff_comments ' => $this->diff_comments,
			'previous_versions ' => $this->previous_versions,
			'diff_context ' => $this->diff_context,
			'filename_format ' => $this->filename_format,
		];
		error_log(var_export($info, TRUE));
	}

	/**
	 * Display the document
	 */
	public function renderDocumentDisplay()
	{
		if ($this->load_failed) {
			// The public page already includes a link back to the listing.
			$link = is_authenticated() ?
				'<a href="?id=agreement">Back to listing</a>' : '';
			return '<div class="error">Could not load this agreement.</div>' . $link;
		}

		$fields = $this->getFormattedFields();
		$condition = $this->renderExpiredNotice() .
			$this->displayPreviousVersions();

		$date = $this->Date->toString();
		$date_parts = formatDateParts($date);
		$cmty_name = $this->cmty->getName();
		$content = $this->renderDocumentContent();
		$related_minutes = $this->getRelatedMinutes();
		$admin_info = $this->renderAdminActions();
		$current_date = date('r');

		return <<<EOHTML
	<div class="agreement">
		{$this->renderPrintLink()}

		<h1 class="agreement_doc">{$fields['title']}</h1>
		{$admin_info}

		<div class="info">
			{$related_minutes}
			<div class="meta">
				{$date_parts['year']} {$date_parts['month']} {$date_parts['day']}
				&nbsp;&centerdot;&nbsp;{$cmty_name}
			</div>
			{$condition}
			{$content}
		</div>
	</div>

	<p class="print_date">As of: {$current_date}</p>
EOHTML;
	}

	private function renderPrintLink()
	{
		return <<<EOHTML
	<div id="print_version_link">
		<button id="print_document" class="secondary">🖨 print</button>
	</div>
EOHTML;
	}
}

?>
