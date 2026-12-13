<?php
require_once __DIR__ . '/class_search.php';

$Search = new Search();
$Search->parseGetVars();
set_default_search_params($Search);
$Search->toString();

function set_default_search_params(&$Search) {

	if (!is_authenticated()) {
		$Search->setDocType('agreements');
		return $Search;		
	}

	if (($_GET['id'] == 'home') || ($_GET['id'] == 'login') || empty($_GET)) {
		$Search->setDocType('all');

		$now = new DateTimeImmutable();

		$cur_year = (int)$now->format('Y');
		$cur_month = (int)$now->format('n');
		$Search->setEndDate($cur_year, $cur_month);

		$threeMonthsAgo = $now->modify('-3 months');
		$prev_year = (int)$threeMonthsAgo->format('Y');
		$prev_month = (int)$threeMonthsAgo->format('n');
		$Search->setStartDate($prev_year, $prev_month);
	}

	return $Search;
}
?>
