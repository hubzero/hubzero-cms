<?php
/**
 * @package    framework
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Cache\Tests\Storage;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * FileTest
 */
class FileTest extends AbstractCache
{
	/**
	 * Test setup
	 *
	 * @return  void
	 */
	public function setup(): void
	{
		parent::setup();

		$this->cache->setDefaultDriver('file');
	}

	/**
	 * Clear out any leftover test data
	 *
	 * @return  void
	 */
	public function tearDown(): void
	{
		$this->cache->clean();
	}

	/**
	 * Get the files stored for the 'damaged' group
	 *
	 * @return  array
	 */
	private function files()
	{
		return glob($this->cache->getDirectory() . DIRECTORY_SEPARATOR . 'damaged' . DIRECTORY_SEPARATOR . '*');
	}

	/**
	 * Contents that a cache file should never have, but can end up with
	 *
	 * @return  array
	 */
	public static function damagedProvider()
	{
		return [
			'empty'        => [''],
			'cut short'    => [substr(serialize(['time' => 1, 'value' => 'old', 'ttl' => 9999999999]), 0, 30)],
			'not an array' => [serialize('text')],
			'no ttl'       => [serialize(['value' => 'old'])],
		];
	}

	/**
	 * Test that a damaged file is a cache miss and can be stored again
	 *
	 * @param   string  $contents
	 * @return  void
	 */
	#[DataProvider('damagedProvider')]
	public function testDamagedFileIsAMiss($contents)
	{
		$this->cache->put('damaged.key', 'old', 10);

		$files = $this->files();
		$this->assertCount(1, $files);
		file_put_contents($files[0], $contents);

		$this->assertNull($this->cache->get('damaged.key'));
		$this->assertFalse($this->cache->has('damaged.key'));

		$this->assertTrue($this->cache->add('damaged.key', 'new', 10));
		$this->assertEquals('new', $this->cache->get('damaged.key'));
	}

	/**
	 * Test that storing an item again leaves only its own file behind
	 *
	 * @return  void
	 */
	public function testPutLeavesNoTemporaryFiles()
	{
		$this->cache->put('damaged.key', 'one', 10);
		$this->cache->put('damaged.key', 'two', 10);

		$this->assertCount(1, $this->files());
		$this->assertEquals('two', $this->cache->get('damaged.key'));
	}

	/**
	 * Test that garbage collection gets past a damaged file
	 *
	 * @return  void
	 */
	public function testGcRemovesExpiredAndSkipsDamaged()
	{
		$this->cache->put('damaged.broken', 'value', 10);
		$files = $this->files();
		file_put_contents($files[0], '');

		$this->cache->put('damaged.expired', 'value', -1);
		$this->cache->put('damaged.valid', 'value', 10);

		$this->assertTrue($this->cache->gc());

		$this->assertCount(2, $this->files());
		$this->assertEquals('value', $this->cache->get('damaged.valid'));
	}
}
