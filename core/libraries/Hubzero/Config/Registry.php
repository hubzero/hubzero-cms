<?php

/**
 * @package    framework
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Config;

use stdClass;

/**
 * Registry class
 *
 * Based on Joomla's JRegistry class
 *
 * @implements \ArrayAccess<string, mixed>
 * @implements \IteratorAggregate<string, mixed>
 */
class Registry implements \JsonSerializable, \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * Data container
     *
     * @var  object
     */
    protected $data;

    /**
     * Path separator
     *
     * @var  non-empty-string
     */
    public $separator = '.';

    /**
     * Constructor
     *
     * @param   mixed   $data    The data to bind to the new object.
     * @param   string|null  $format  Optional format to parse string data as
     * @return  void
     */
    public function __construct($data = null, $format = null)
    {
        // Instantiate the internal data object.
        $this->data = new stdClass();

        // Optionally load supplied data.
        if ($data) {
            $this->parse($data, (string) $format);
        }
    }

    /**
     * Magic function to clone the registry object.
     *
     * @return  object
     */
    public function __clone()
    {
        $this->data = unserialize(serialize($this->data));
    }

    /**
     * Magic function to render this object as a string using default args of toString method.
     *
     * @return  string
     */
    public function __toString()
    {
        return $this->toString();
    }

    /**
     * Reset all internal data
     *
     * @return  void
     */
    public function reset()
    {
        $this->data = new stdClass();
    }

    /**
     * Gets this object represented as an ArrayIterator.
     *
     * This allows the data properties to be accessed via a foreach statement.
     *
     * @return  \ArrayIterator<string, mixed>  This object represented as an ArrayIterator.
     * @see     IteratorAggregate::getIterator()
     */
    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new \ArrayIterator((array) $this->data);
    }

    /**
     * Count elements of the data object
     *
     * @return  integer  The custom count as an integer.
     */
    #[\ReturnTypeWillChange]
    public function count()
    {
        return count(get_object_vars($this->data));
    }

    /**
     * Implementation for the JsonSerializable interface.
     * Allows us to pass Registry objects to json_encode.
     *
     * @return  mixed
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return $this->data;
    }

    /**
     * Sets a default value if not already assigned.
     *
     * @param   string  $key      The name of the parameter.
     * @param   mixed   $default  An optional value for the parameter; it is stored as a string.
     * @return  string  The value set, or the default if the value was not previously set (or null).
     */
    public function def($key, $default = '')
    {
        $value = $this->get($key, (string) $default);

        $this->set($key, $value);

        return $value;
    }

    /**
     * Check if a registry path exists.
     *
     * @param   string  $path  Registry path
     * @return  boolean
     */
    public function has($path)
    {
        $default = microtime(true);

        return $this->get($path, $default) !== $default;
    }

    /**
     * Get a registry value.
     *
     * @param   string|null|mixed  $path     Registry path (e.g. config.cache.file)
     * @param   mixed   $default  Optional default value, returned if the internal value is null.
     * @return  mixed   Value of entry or null
     */
    public function get($path, $default = null)
    {
        // Return default value if path is empty
        if (empty($path)) {
            return $default;
        }

        if (!strpos($path, $this->separator)) {
            return (isset($this->data->$path)
                && $this->data->$path !== '') ? $this->data->$path : $default;
        }

        // Explode the registry path into an array
        $nodes = explode($this->separator, $path);

        // Initialize the current node to be the registry root.
        $node = $this->data;

        // Traverse the registry to find the correct node for the result.
        foreach ($nodes as $n) {
            if (is_array($node) && isset($node[$n])) {
                $node = $node[$n];
                continue;
            }

            if (!isset($node->$n)) {
                return $default;
            }

            $node = $node->$n;
        }

        // isset() let no null through; an empty string counts as unset
        if ($node === '') {
            return $default;
        }

        return $node;
    }

    /**
     * Set a registry value.
     *
     * @param   string  $path       Registry Path (e.g. config.cache.file)
     * @param   mixed   $value      Value of entry
     * @param   non-empty-string|null  $separator  The key separator
     * @return  $this  This method is chainable
     */
    public function set($path, $value, $separator = null)
    {
        if (empty($separator)) {
            $separator = $this->separator;
        }

        // Explode the registry path into an array and remove empty
        // nodes that occur as a result of a double separator. ex: foo..test
        // Finally, re-key the array so they are sequential.
        $nodes = array_values(array_filter(explode($separator, $path), static fn ($value) => $value !== ''));

        if (!$nodes) {
            return $this;
        }

        // Initialize the current node to be the registry root.
        $node = $this->data;

        // Traverse the registry to find the correct node for the result.
        for ($i = 0, $n = count($nodes) - 1; $i < $n; $i++) {
            if (is_object($node)) {
                if (!isset($node->{$nodes[$i]}) && ($i != $n)) {
                    $node->{$nodes[$i]} = new stdClass();
                }

                // Pass the child as pointer in case it is an object
                $node = &$node->{$nodes[$i]};

                continue;
            }

            if (is_array($node)) {
                if (!isset($node[$nodes[$i]]) && ($i != $n)) {
                    $node[$nodes[$i]] = new stdClass();
                }

                // Pass the child as pointer in case it is an array
                $node = &$node[$nodes[$i]];
            }
        }

        // Get the old value if exists so we can return it
        if (is_object($node)) {
            $node->{$nodes[$i]} = $value;
        } elseif (is_array($node)) {
            $node[$nodes[$i]] = $value;
        }

        return $this;
    }

    /**
     * Load the contents of a file into the registry
     *
     * @param   string   $file  Path to file to load
     * @return  string|false  The file's contents
     * @throws  \InvalidArgumentException
     */
    public function read($file)
    {
        if (is_file($file)) {
            return file_get_contents($file);
        }

        throw new \InvalidArgumentException(sprintf('File does not exist at path %s', $file));
    }

    /**
     * Write the contents of the registry to a file
     *
     * @param   string   $file     Path to file to load
     * @param   string   $format   Format of the file [optional: defaults to JSON]
     * @param   mixed    $options  Options used by the formatter
     * @return  boolean  True on success
     */
    public function write($file, $format = 'json', $options = [])
    {
        return file_put_contents($file, $this->processor($format)->objectToString($this->data, $options)) !== false;
    }

    /**
     * Load a string into the registry
     *
     * @param   string|array|object|mixed   $data     String to load into the registry
     * @param   string   $format   Format of the string
     * @param   mixed    $options  Options used by the formatter
     * @return  boolean  True on success
     */
    public function parse($data, $format = '', $options = [])
    {
        // A Registry keeps its values out of sight of get_object_vars(), so
        // bind() would have copied none of them: a plugin's params, which the
        // plugin loader turns into a Registry, came out empty
        if ($data instanceof self) {
            $data = $data->toObject();
        }

        if (is_array($data) || is_object($data)) {
            $this->bind($this->data, $data);
        } elseif (!empty($data) && is_string($data)) {
            // See if it's a file or a string
            if (is_file($data) && is_readable($data)) {
                $contents = $this->read($data);
                if ($contents === false) {
                    return false;
                }
                $data = $contents;
            }

            if (!$format) {
                foreach ($this->processors() as $name => $processor) {
                    if ($processor->canParse($data)) {
                        $format = $name;
                        break;
                    }
                }

                if (!$format) {
                    return false;
                }
            }

            $obj = $this->processor($format)->stringToObject($data, $options);

            $this->bind($this->data, $obj);
        }

        return true;
    }

    /**
     * Merge a Registry object into this one
     *
     * @param   mixed    $source     Source data to merge.
     * @param   boolean  $recursive  True to support recursive merge the children values.
     * @return  boolean  True on success
     */
    public function merge($source, $recursive = false)
    {
        if (!$source) {
            return false;
        }

        // If the source isn't already a Registry
        // we'll turn it into one
        if (!is_array($source)) {
            if (!($source instanceof Registry) && !(is_object($source) && method_exists($source, 'toArray'))) {
                $source = new self($source);
            }

            $source = $source->toArray();
        }

        // Load the variables into the registry's default namespace.
        $this->bind($this->data, $source, $recursive, false);

        return true;
    }

    /**
     * Transforms a namespace to an array
     *
     * @return  array<mixed>  An associative array holding the namespace data
     */
    public function toArray()
    {
        return (array) $this->asArray($this->data);
    }

    /**
     * Transforms a namespace to an object
     *
     * @return  object  An an object holding the namespace data
     */
    public function toObject()
    {
        return $this->data;
    }

    /**
     * Get a namespace in a given string format
     *
     * @param   string  $format   Format to return the string in
     * @param   mixed   $options  Parameters used by the formatter, see formatters for more info
     * @return  string  Namespace in string format
     */
    public function toString($format = 'json', $options = [])
    {
        return $this->processor($format)->objectToString($this->data, $options);
    }

    /**
     * Get the list of all available processors
     *
     * @return  array<string, Processor>
     */
    public function processors()
    {
        return Processor::all();
    }

    /**
     * Get the processor for a specific format
     *
     * @param   string  $format  Format to return the processor for
     * @return  Processor
     */
    public function processor($format = 'json')
    {
        return Processor::instance($format);
    }

    /**
     * Method to recursively bind data to a parent object.
     *
     * @param   object   $parent     The parent object on which to attach the data values.
     * @param   mixed    $data       An array or object of data to bind to the parent object.
     * @param   boolean  $recursive  True to support recursive bindData.
     * @param   boolean  $allowNull  True to allow null values.
     * @return  void
     */
    protected function bind($parent, $data, $recursive = true, $allowNull = true)
    {
        // Ensure the input data is an array.
        $data = is_object($data)
            ? get_object_vars($data)
            : (array) $data;

        foreach ($data as $k => $v) {
            if (!$allowNull && !(($v !== null) && ($v !== ''))) {
                continue;
            }

            // range(0, -1) is [0, -1], so without the emptiness test an empty
            // array counted as associative and came back as an empty object -
            // [] to {} on every round trip, and a TypeError for anything that
            // then did in_array() or count() on it.
            if (
                $recursive
                && ((is_array($v) && $v !== [] && array_keys($v) !== range(0, count($v) - 1)) || is_object($v))
            ) {
                if (!isset($parent->$k) || !is_object($parent->$k)) {
                    $parent->$k = new stdClass();
                }

                $this->bind($parent->$k, $v, $recursive, $allowNull);
                continue;
            }

            $parent->$k = $v;
        }
    }

    /**
     * Method to recursively convert an object of data to an array.
     *
     * @param   object|mixed  $data  An object of data to return as an array.
     * @return  array<mixed>   Array representation of the input object.
     */
    protected function asArray($data)
    {
        $array = [];

        if (is_object($data)) {
            $data = get_object_vars($data);
        }

        foreach ($data as $k => $v) {
            if (is_object($v) || is_array($v)) {
                $array[$k] = $this->asArray($v);
                continue;
            }
            $array[$k] = $v;
        }

        return $array;
    }

    /**
     * Method to extract a sub-registry from path
     *
     * @param   string  $path  Registry path (e.g. config.cache.file)
     * @return  mixed   Registry object if data is present
     */
    public function extract($path)
    {
        $data = $this->get($path);

        if (is_null($data)) {
            return null;
        }

        return new self($data);
    }

    /**
     * Dump to one dimension array.
     *
     * @param   string|null  $separator  The key separator.
     * @return  array<mixed>   Dumped array.
     */
    public function flatten($separator = null)
    {
        $array = [];

        $this->toFlatten($separator, $this->data, $array);

        return $array;
    }

    /**
     * Method to recursively convert data to one dimension array.
     *
     * @param   string|null        $separator  The key separator.
     * @param   array<mixed>|object|null  $data       Data source of this scope.
     * @param   array<mixed>         &$array     The result array, it is pass by reference.
     * @param   string        $prefix     Last level key prefix.
     * @return  void
     */
    protected function toFlatten($separator = null, $data = null, &$array = [], $prefix = '')
    {
        $data = (array) $data;

        if (empty($separator)) {
            $separator = $this->separator;
        }

        foreach ($data as $k => $v) {
            $key = $prefix ? $prefix . $separator . $k : $k;

            if (is_object($v) || is_array($v)) {
                $this->toFlatten($separator, $v, $array, $key);
                continue;
            }

            $array[$key] = $v;
        }
    }

    /**
     * Determine if the given configuration option exists.
     *
     * @param   mixed $offset
     * @return  bool
     */
    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return $this->has($offset);
    }

    /**
     * Get a configuration option.
     *
     * @param   mixed $offset
     * @return  mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->get($offset);
    }

    /**
     * Set a configuration option.
     *
     * @param   mixed   $offset
     * @param   mixed   $value
     * @return  void
     */
    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        $this->set($offset, $value);
    }

    /**
     * Unset a configuration option.
     *
     * @param   mixed $offset
     * @return  void
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        $this->set($offset, null);
    }
}
