<?php
/**
 * @package    framework
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Cache\Storage;

use Hubzero\Error\Exception\RuntimeException;
use Hubzero\Cache\Auditor;
use DirectoryIterator;

/**
 * File storage for Cache manager
 */
class File extends None
{
	/**
	 * The file cache directory
	 *
	 * @var  string
	 */
	protected $directory;

	/**
	 * A list of files to ignore
	 *
	 * @var  array
	 */
	protected static $skip = array(
		'.svn',
		'cvs',
		'.ds_store',
		'__macosx',
		'index.html',
		'site.css',
		'site.less.cache'
	);

	/**
	 * Create a new file cache store instance.
	 *
	 * @param   array  $options
	 * @return  void
	 */
	public function __construct(array $options = array())
	{
		parent::__construct($options);

		if (!isset($this->options['chmod']))
		{
			$this->options['chmod'] = null;
		}

		$this->directory = $this->cleanPath($this->options['cachebase']);

		// The path names a client's directory inside the cache directory, and
		// on a new install neither of them is there yet
		if (!is_dir($this->directory))
		{
			mkdir($this->directory, 0775, true);
		}

		if (!is_dir($this->directory) || !is_readable($this->directory) || !is_writable($this->directory))
		{
			throw new RuntimeException('Cache path should be directory with available read/write access.');
		}
	}

	/**
	 * Test to see if the cache storage is available.
	 *
	 * @return  boolean  True on success, false otherwise.
	 */
	public static function isAvailable()
	{
		$conf = new \Hubzero\Config\Repository('site');
		return is_writable($conf->get('cache_path', PATH_APP . DIRECTORY_SEPARATOR . 'cache'));
	}

	/**
	 * Add an item to the cache only if it doesn't already exist
	 *
	 * @param   string  $key
	 * @param   mixed   $value
	 * @param   int     $minutes
	 * @return  void
	 */
	public function add($key, $value, $minutes)
	{
		if ($this->has($key))
		{
			return false;
		}

		return $this->put($key, $value, $minutes);
	}

	/**
	 * Store an item in the cache for a given number of minutes.
	 *
	 * @param   string  $key
	 * @param   mixed   $value
	 * @param   int     $minutes
	 * @return  void
	 */
	public function put($key, $value, $minutes)
	{
		$file = $this->path($key);

		$data = array(
			'time'  => time(),
			'value' => $value,
			'ttl'   => $this->expiration($minutes)
		);

		return $this->writeCacheFile($file, $data);
	}

	/**
	 * Store an item in the cache indefinitely.
	 *
	 * @param   string  $key
	 * @param   mixed   $value
	 * @return  void
	 */
	public function forever($key, $value)
	{
		return $this->put($key, $value, 0);
	}

	/**
	 * Retrieve an item from the cache by key.
	 *
	 * @param   string  $key
	 * @return  mixed
	 */
	public function get($key)
	{
		$data = $this->readCacheFile($this->path($key));

		// An expired entry is left for put() to replace. Deleting it here
		// could take away the entry another request has just refreshed.
		if (!$data || $this->isDataExpired($data))
		{
			return null;
		}

		return $data['value'];
	}

	/**
	 * Check if an item exists in the cache
	 *
	 * @param   string  $key
	 * @return  bool
	 */
	public function has($key)
	{
		$data = $this->readCacheFile($this->path($key));

		return $data && !$this->isDataExpired($data);
	}

	/**
	 * Remove an item from the cache.
	 *
	 * @param   string  $key
	 * @return  bool
	 */
	public function forget($key)
	{
		return $this->deleteCacheFile($this->path($key));
	}

	/**
	 * Remove all items from the cache.
	 *
	 * @param   string  $group
	 * @return  void
	 */
	public function clean($group = null)
	{
		$path = $this->directory . ($group ? DIRECTORY_SEPARATOR . $group : '');
		$root = ($path == $this->directory);

		if (is_dir($path))
		{
			foreach (new DirectoryIterator($path) as $file)
			{
				if ($file->isDot())
				{
					continue;
				}
				if ($root && in_array(strtolower($file->getFilename()), static::$skip))
				{
					continue;
				}
				if ($file->isDir())
				{
					$subgroup = ($group ? $group . DIRECTORY_SEPARATOR : '') . $file->getFilename();
					$this->clean($subgroup);
				}
				else
				{
					$this->deleteCacheFile($file->getPathname());
				}
			}

			if (!$root)
			{
				@rmdir($path);
			}
		}
	}

	/**
	 * Garbage collect expired cache data
	 *
	 * @param   string  $group
	 * @return  void
	 */
	public function gc($group = null)
	{
		$result = true;

		$path = $this->directory . ($group ? DIRECTORY_SEPARATOR . $group : '');

		if (is_dir($path))
		{
			foreach (new DirectoryIterator($path) as $file)
			{
				if ($file->isDot() || in_array(strtolower($file->getFilename()), static::$skip))
				{
					continue;
				}

				if ($file->isDir())
				{
					$result = $this->gc($file->getFilename());

					if (!$result)
					{
						break;
					}

					continue;
				}

				$data = $this->readCacheFile($file->getPathname());

				// Not a cache entry, or one that is still being written
				if (!$data)
				{
					continue;
				}

				if ($this->isDataExpired($data))
				{
					$result = $this->deleteCacheFile($file->getPathname());
				}
			}
		}

		return $result;
	}

	/**
	 * Get all cached data
	 *
	 * @return  array
	 */
	public function all()
	{
		$path = $this->directory;

		$data = array();

		$dirIterator = new DirectoryIterator($path);
		foreach ($dirIterator as $folder)
		{
			if ($folder->isDot() || !$folder->isDir())
			{
				continue;
			}

			$name = $folder->getFilename();

			$item = new Auditor($name);

			$files = new DirectoryIterator($path . DIRECTORY_SEPARATOR . $name);

			foreach ($files as $file)
			{
				if ($file->isDot() || $file->isDir() || in_array(strtolower($file->getFilename()), static::$skip))
				{
					continue;
				}

				$item->tally(filesize($path . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR . $file->getFilename()) / 1024);
			}

			$data[$name] = $item;
		}

		return $data;
	}

	/**
	 * Get the expiration time based on the given minutes.
	 *
	 * @param   integer  $minutes
	 * @return  integer
	 */
	protected function expiration($minutes)
	{
		if ($minutes === 0)
		{
			return 9999999999;
		}

		return time() + ($minutes * 60);
	}

	/**
	 * Get the working directory of the cache.
	 *
	 * @return  string
	 */
	public function getDirectory()
	{
		return $this->directory;
	}

	/**
	 * Get the full path for the given cache key.
	 *
	 * @param   string  $key
	 * @return  string
	 */
	protected function path($key)
	{
		$parts = explode('.', $key);

		$path = array_shift($parts);
		$path = $this->directory . ($path ? DIRECTORY_SEPARATOR . $this->cleanPath($path) : '');

		return $path . DIRECTORY_SEPARATOR . $this->id($key) . '.php';
	}

	/**
	 * Strip additional / or \ in a path name
	 *
	 * @param   string  $path  The path to clean
	 * @param   string  $ds    Directory separator (optional)
	 * @return  string  The cleaned path
	 */
	protected function cleanPath($path, $ds = DIRECTORY_SEPARATOR)
	{
		$path = trim($path);

		// Remove double slashes and backslahses and convert
		// all slashes and backslashes to DIRECTORY_SEPARATOR
		return preg_replace('#[/\\\\]+#', $ds, $path);
	}

	/**
	 * Read a cache file.
	 *
	 * A file that is missing, empty, damaged or not readable is a cache miss,
	 * not an error: the caller then rebuilds the value and stores it again.
	 *
	 * @param   string      $filename
	 * @return  array|null  The stored data, or null if there is none to use
	 */
	protected function readCacheFile($filename)
	{
		if (!file_exists($filename))
		{
			return null;
		}

		// Another request can delete the file after the check above
		$data = @unserialize(file_get_contents($filename));

		if (!is_array($data) || !isset($data['ttl']) || !array_key_exists('value', $data))
		{
			return null;
		}

		return $data;
	}

	/**
	 * Write a cache file.
	 *
	 * The data goes to a temporary file that is then renamed into place, so
	 * other requests see the old entry or the new one, never an empty or a
	 * partial file. If the write fails, the old entry stays as it was.
	 *
	 * @param   string  $filename
	 * @param   array   $data
	 * @return  bool
	 */
	protected function writeCacheFile($filename, $data)
	{
		$dir = pathinfo($filename, PATHINFO_DIRNAME);

		if (!is_dir($dir))
		{
			// Another request can create the directory first
			$mod = $this->options['chmod'] ? $this->options['chmod'] : 0777;
			@mkdir($dir, $mod);
		}

		$temp = $filename . '.' . bin2hex(random_bytes(8)) . '.tmp';

		// Failures are suppressed because the error handler ends the request on
		// a warning. It still logs them, and the page can do without the cache.
		if (@file_put_contents($temp, serialize($data)) !== false)
		{
			if ($this->options['chmod'])
			{
				@chmod($temp, $this->options['chmod']);
			}

			if (@rename($temp, $filename))
			{
				return true;
			}
		}

		$this->deleteCacheFile($temp);

		return false;
	}

	/**
	 * Delete a cache file. One that is already gone counts as deleted.
	 *
	 * @param   string  $filename
	 * @return  bool
	 */
	protected function deleteCacheFile($filename)
	{
		if (!file_exists($filename) || @unlink($filename))
		{
			return true;
		}

		clearstatcache(true, $filename);

		return !file_exists($filename);
	}

	/**
	 * Check if the given data is expired
	 *
	 * @param   array    $data
	 * @return  boolean
	 */
	protected function isDataExpired(array $data)
	{
		return $data['ttl'] !== 0 && time() > $data['ttl'];
	}
}
