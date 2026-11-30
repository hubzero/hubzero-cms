<?php

/**
 * @package    framework
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Events;

use InvalidArgumentException;
use Closure;

/**
 * Implementation of a DispatcherInterface supporting
 * prioritized listeners.
 *
 * Inspired by the Joomla Framework Event package,
 * and the Laravel event handler.
 */
class Dispatcher implements DispatcherInterface
{
    /**
     * An array of ListenersPriorityQueue indexed
     * by the event names.
     *
     * @var  array<mixed>
     */
    protected $listeners = [];

    /**
     * An array of ListenersPriorityQueue indexed
     * by the event names.
     *
     * @var  array<mixed>
     */
    protected $loaders = [];

    /**
     * Names of the listener groups that have already been loaded.
     *
     * @var  array<mixed>
     */
    protected $loadedGroups = [];

    /**
     * Count the number of registered event.
     *
     * @return  static  The numer of registered events.
     */
    public function addListenerLoader(LoaderInterface $loader)
    {
        if (!isset($this->loaders[$loader->getName()])) {
            //$loader->setDispatcher($this);

            $this->loaders[$loader->getName()] = $loader;
        }

        return $this;
    }

    /**
     * Remove a listener laoder from this dispatcher.
     *
     * @param   LoaderInterface|string  $loader  The event object or name.
     * @return  Dispatcher  This method is chainable.
     */
    public function removeListenerLoader($loader)
    {
        if ($loader instanceof LoaderInterface) {
            $loader = $loader->getName();
        }

        if (isset($this->loaders[$loader])) {
            unset($this->loaders[$loader]);
        }

        return $this;
    }

    /**
     * Remove a listener laoder from this dispatcher.
     *
     * @return  array<mixed>
     */
    public function getListenerLoaders()
    {
        return $this->loaders;
    }

    /**
     * Add multiple listeners to this dispatcher. If a string is passed, it will loop
     * through the list of listener loaders.
     *
     * @param   array<mixed>|string  $listeners  The listener
     * @param   array<mixed>         $events     An associative array of event names as keys
     *                                    and the corresponding listener priority as values.
     * @return  Dispatcher    This method is chainable.
     */
    public function addListeners($listeners, array $events = [])
    {
        if (is_string($listeners)) {
            // A group is loaded at most once. The loaders build a fresh set of
            // objects every time they run, so loading a group twice would leave
            // two instances of every listener in it registered for the same
            // events and each of them would answer.
            if (isset($this->loadedGroups[$listeners])) {
                return $this;
            }

            $this->loadedGroups[$listeners] = true;

            $loaded = [];
            foreach ($this->getListenerLoaders() as $loader) {
                $loaded += $loader->loadListeners($listeners);
            }

            // Some of the group may be registered already, on their own:
            // Plugin::import() registers a group's plugins without loading
            // the group. The objects just built are new ones, which
            // hasListener() does not recognise, so leave out any class that
            // already has an object registered, or both would answer.
            $registered = $this->registeredClasses();
            $listeners  = [];
            foreach ($loaded as $listener) {
                if (is_object($listener) && isset($registered[get_class($listener)])) {
                    continue;
                }
                $listeners[] = $listener;
            }
        }

        foreach ($listeners as $listener) {
            if (!$listener) {
                continue;
            }
            if (!$this->hasListener($listener)) {
                $this->addListener($listener, $events);
            }
        }

        return $this;
    }

    /**
     * The classes of the objects registered as listeners, unwrapped
     *
     * @return  array<string, true>
     */
    protected function registeredClasses()
    {
        $classes = [];

        foreach ($this->listeners as $queue) {
            foreach ($queue->getAll() as $listener) {
                if ($listener instanceof WrappedListener) {
                    $listener = $listener->getWrappedListener();
                }
                if (is_object($listener) && !($listener instanceof Closure)) {
                    $classes[get_class($listener)] = true;
                }
            }
        }

        return $classes;
    }

    /**
     * Add a listener to this dispatcher, only if not already registered to these events.
     * If no events are specified, it will be registered to all events matching it's methods name.
     * In the case of a closure, you must specify at least one event name.
     *
     * @param   object|Closure|mixed  $listener  The listener
     * @param   array<mixed>|string           $events    An associative array of event names as keys
     *                                     and the corresponding listener priority as values.
     * @return  Dispatcher  This method is chainable.
     * @throws  InvalidArgumentException
     */
    public function addListener($listener, $events = [])
    {
        if (!is_object($listener)) {
            throw new InvalidArgumentException('The given listener is not an object.');
        }

        if (is_string($events)) {
            $events = [$events => Priority::NORMAL];
        }

        // We deal with a closure.
        if ($listener instanceof Closure) {
            if (empty($events)) {
                throw new InvalidArgumentException('No event name(s) and priority specified for the Closure listener.');
            }

            foreach ($events as $name => $priority) {
                $name = (strstr($name, '.') ? ltrim((string) strstr($name, '.'), '.') : $name);

                if (!isset($this->listeners[$name])) {
                    $this->listeners[$name] = new ListenersPriorityQueue();
                }

                $this->listeners[$name]->add($listener, $priority);
            }

            return $this;
        }

        // We deal with a "normal" object.
        $methods = get_class_methods($listener);

        if (!empty($events)) {
            $methods = array_intersect($methods, array_keys($events));
        }

        // Backwards compatibility
        if (!($listener instanceof ListenerInterface)) {
            $listener = new WrappedListener($listener);
        }

        foreach ($methods as $event) {
            if (!isset($this->listeners[$event])) {
                $this->listeners[$event] = new ListenersPriorityQueue();
            }

            $priority = isset($events[$event]) ? $events[$event] : Priority::NORMAL;

            $this->listeners[$event]->add($listener, $priority);
        }

        return $this;
    }

    /**
     * Thsi is an alias for addListener()
     *
     * @param   mixed  $listener
     * @param   array<mixed>|string  $events  Event names as keys, or one event name
     * @return   \Hubzero\Events\Dispatcher
     * @throws  InvalidArgumentException
     */
    public function listen($listener, $events = [])
    {
        return $this->addListener($listener, $events);
    }

    /**
     * [!] Compatibility
     *
     * @param   object  $listener  The listener.
     * @return  \Hubzero\Events\Dispatcher
     */
    public function attach($listener)
    {
        return $this->addListener($listener);
    }

    /**
     * Get the priority of the given listener for the given event.
     *
     * @param   object  $listener  The listener.
     * @param   mixed   $event     The event object or name.
     * @return  mixed   The listener priority or null if the listener doesn't exist.
     */
    public function getListenerPriority($listener, $event)
    {
        $event = $this->resolveEventName($event);

        if (isset($this->listeners[$event])) {
            return $this->listeners[$event]->getPriority($listener);
        }

        return null;
    }

    /**
     * Get the listeners registered to the given event.
     *
     * @param   mixed  $event  The event object or name.
     * @return  array<mixed>  An array of registered listeners sorted according to their priorities.
     */
    public function getListeners($event = null)
    {
        $event = $this->resolveEventName($event);

        if ($event) {
            if (isset($this->listeners[$event])) {
                return $this->listeners[$event]->getAll();
            }
            return [];
        }

        return $this->listeners;
    }

    /**
     * Tell if the given listener has been added.
     * If an event is specified, it will tell if the listener is registered for that event.
     *
     * @param   object   $listener  The listener.
     * @param   mixed    $event     The event object or name.
     * @return  boolean  True if the listener is registered, false otherwise.
     */
    public function hasListener($listener, $event = null)
    {
        if ($event) {
            $event = $this->resolveEventName($event);

            if (isset($this->listeners[$event])) {
                return $this->listeners[$event]->has($listener);
            }
        } else {
            foreach ($this->listeners as $queue) {
                if ($queue->has($listener)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Remove the given listener from this dispatcher.
     * If no event is specified, it will be removed from all events it is listening to.
     *
     * @param   object  $listener  The listener to remove.
     * @param   mixed   $event     The event object or name.
     * @return  $this  This method is chainable.
     */
    public function removeListener($listener, $event = null)
    {
        if ($event) {
            $event = $this->resolveEventName($event);

            if (isset($this->listeners[$event])) {
                $this->listeners[$event]->remove($listener);
            }
        } else {
            foreach ($this->listeners as $queue) {
                $queue->remove($listener);
            }
        }

        return $this;
    }

    /**
     * This is an alias for removeListener()
     *
     * @param   object  $listener  The listener to remove.
     * @param   mixed   $event     The event object or name.
     * @return  $this  This method is chainable.
     */
    public function forget($listener, $event = null)
    {
        return $this->removeListener($listener, $event);
    }

    /**
     * Clear the listeners in this dispatcher.
     * If an event is specified, the listeners will be cleared only for that event.
     *
     * @param   mixed   $event  The event object or name.
     * @return  $this  This method is chainable.
     */
    public function clearListeners($event = null)
    {
        if ($event) {
            $event = $this->resolveEventName($event);

            if (isset($this->listeners[$event])) {
                unset($this->listeners[$event]);
            }
        } else {
            $this->listeners = [];
        }

        return $this;
    }

    /**
     * Count the number of registered listeners for the given event.
     *
     * @param   Event|string  $event  The event object or name.
     * @return  integer  The number of registered listeners for the given event.
     */
    public function countListeners($event)
    {
        $event = $this->resolveEventName($event);

        return isset($this->listeners[$event]) ? count($this->listeners[$event]) : 0;
    }

    /**
     * Trigger an event.
     *
     * @param   mixed  $event  The event object or name.
     * @param   array<mixed>  $args
     * @return  array<mixed>  The event after being passed through all listeners.
     */
    public function trigger($event, $args = [])
    {
        if (!($event instanceof Event)) {
            if (isset($this->events[$event])) {
                $event = $this->events[$event];
            } else {
                $event = new Event($event);
            }
        }

        // If a listener group was specified
        // lazy load the listeners.
        if ($group = $event->getGroup()) {
            $this->addListeners($group);
        }

        // Attach any incoming aruments
        foreach ((array) $args as $name => $arg) {
            $event->addArgument($name, $arg);
        }

        // Are there any listeners for this event?
        if (isset($this->listeners[$event->getName()])) {
            foreach ($this->listeners[$event->getName()] as $listener) {
                // Call the event listener
                // A listener is only ever registered for events it has a method
                // for (a wrapped one forwards it), so it can always be called
                $handler = $listener instanceof Closure ? $listener : [$listener, $event->getName()];
                $response = is_callable($handler) ? call_user_func($handler, $event) : null;

                // Attach response
                if (!is_null($response)) {
                    $event->addResponse($response);
                }

                // Is propagation stopped?
                if ($event->isStopped()) {
                    break;
                }
            }
        }

        return $event->getResponse();
    }

    /**
     * Trigger an event.
     *
     * @param   mixed  $event  The event object or name.
     * @return  string  The event after being passed through all listeners.
     */
    protected function resolveEventName($event)
    {
        if ($event instanceof Event) {
            $event = $event->getName();
        }
        return $event;
    }
}
