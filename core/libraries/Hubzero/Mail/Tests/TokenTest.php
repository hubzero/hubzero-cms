<?php
/**
 * @package    framework
 * @copyright  Copyright (c) 2005-2026 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Mail\Tests;

use Hubzero\Mail\Token;
use Hubzero\Test\Basic;
use ReflectionClass;

/**
 * Email token tests
 */
class TokenTest extends Basic
{
	/**
	 * A token builder with a key of its own, as the constructor reads
	 * the hub's from /etc/hubmail_gw.conf
	 *
	 * @return  Token
	 */
	protected function encryptor()
	{
		$class = new ReflectionClass(Token::class);
		$token = $class->newInstanceWithoutConstructor();

		foreach (array('_key' => '0123456789abcdef', '_iv' => 'fedcba9876543210', '_blocksize' => 8) as $name => $value)
		{
			$property = $class->getProperty($name);
			$property->setAccessible(true);
			$property->setValue($token, $value);
		}

		return $token;
	}

	/**
	 * A token gives back the user and object it was built for
	 *
	 * @return  void
	 */
	public function testVerifyReturnsDetails()
	{
		$encryptor = $this->encryptor();
		$token     = $encryptor->buildEmailToken(1, Token::EMAIL_TOKEN_GROUP_FORUM_SETTING, 1003, 1008);
		$details   = $encryptor->verifyEmailToken($token, Token::EMAIL_TOKEN_GROUP_FORUM_SETTING);

		$this->assertSame(array(1003, 1008), array_slice($details, 0, 2));
		$this->assertSame($encryptor->decryptEmailToken($token), $details);
	}

	/**
	 * A token is no good for another action, even relabelled as one
	 *
	 * @return  void
	 */
	public function testVerifyRejectsOtherAction()
	{
		$encryptor = $this->encryptor();
		$token     = $encryptor->buildEmailToken(1, Token::EMAIL_TOKEN_GROUP_FORUM_SETTING, 1003, 1008);

		$this->assertFalse($encryptor->verifyEmailToken($token, Token::EMAIL_TOKEN_GROUP_CANCEL));
		$this->assertFalse($encryptor->verifyEmailToken('0104' . substr($token, 4), Token::EMAIL_TOKEN_GROUP_CANCEL));
	}

	/**
	 * Altered and malformed tokens are refused without an error
	 *
	 * @return  void
	 */
	public function testVerifyRejectsBadTokens()
	{
		$encryptor = $this->encryptor();
		$action    = Token::EMAIL_TOKEN_GROUP_FORUM_SETTING;
		$token     = $encryptor->buildEmailToken(1, $action, 1003, 1008);
		$altered   = substr($token, 0, -1) . ($token[35] === '0' ? '1' : '0');

		foreach (array('', null, '0103', 'not a token', substr($token, 0, 34), $token . '00', '0103' . str_repeat('z', 32), $altered) as $bad)
		{
			$this->assertFalse($encryptor->verifyEmailToken($bad, $action));
		}
	}
}
