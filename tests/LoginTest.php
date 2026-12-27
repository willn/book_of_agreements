<?php
use PHPUnit\Framework\Attributes\DataProvider;

require_once 'setup.php';

/**
 * Follow a link to a document which needs a login, as a logged-out user.
 */
class LoginTest extends DatabaseTestCase {
	/**
	 * Get a page. This runs in a separate process, since displaying the login
	 * form exits. On the command line, the user is never authenticated.
	 */
	private function getPage($query) {
		$code = <<<'EOPHP'
			parse_str($argv[1], $_GET);
			$_REQUEST = $_GET;
			register_shutdown_function(function() {
				echo 'status: ' . http_response_code();
			});
			require 'index.php';
EOPHP;

		return shell_exec('cd ../public && ' . escapeshellarg(PHP_BINARY) .
			' -r ' . escapeshellarg($code) . ' ' . escapeshellarg($query));
	}

	#[DataProvider('provideDocumentLinks')]
	public function testDocumentLinkDisplaysLoginForm($query) {
		$page = $this->getPage($query);
		$this->assertStringContainsString("action=\"?{$query}\"", $page);

		// the login screen stands alone, it is not inside of the public page
		$this->assertStringNotContainsString('<nav>', $page);

		// a redirect to the login page would lose the requested document
		$this->assertStringNotContainsString('status: 302', $page);
	}

	public static function provideDocumentLinks() {
		return [
			['id=agreement&num=999999'],
			['id=minutes&num=999999'],
		];
	}
}
