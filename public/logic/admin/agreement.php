<?php
require_once __DIR__ . '/../utils.php';
require_once __DIR__ . '/../class_agreement.php';

$update_string = '';
$update = FALSE;
$TempDate = '';
$expired = 0;

# receiving a post of editing agreement, new or old
$Agrms = new Agreement();
if (isset($_POST['admin_post'])) {
	$temp_date = sprintf('%04d-%02d-%02d',
		intval($_POST['year']),
		intval($_POST['month']),
		intval($_POST['day']));

	if ( isset( $_POST['expired'] )) {
		$expired = 1;
	}

	$pub = FALSE;
	if ( isset($_POST['world_public']) && $_POST['world_public'] == 'on') {
		$pub = TRUE;
	}

	$Agrms->setContent(
		$_POST['title'],
		$_POST['summary'], 
		$_POST['full'], 
		$_POST['background'], 
		$_POST['comments'], 
		$_POST['processnotes'], 
		intval($_POST['cid']),
		$temp_date, 
		$expired,
		$pub
	);
	$update = TRUE;
}

if ( isset( $_POST['save'] )) {
	$Agrms->save($update);
}
elseif( isset( $_GET['delete'] )) {
	$Agrms->delete();
}
else {
	echo $Agrms->renderFormDisplay();
}

?>
