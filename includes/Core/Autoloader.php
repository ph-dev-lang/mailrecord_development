<?php
/**
 * MailRecord Autoloader
 *
 * Automatically loads MailRecord classes.
 *
 * @package MailRecord
 */

namespace MailRecord\Core;

if (!defined('ABSPATH')) {
    exit;
}

class Autoloader
{
    /**
     * Namespace prefix for MailRecord classes.
     *
     * @var string
     */
    private static $prefix = 'MailRecord\\';

    /**
     * Prevents registering the autoloader multiple times.
     *
     * @var bool
     */
    private static $registered = false;

    /**
     * Register the autoloader.
     *
     * @return void
     */
    public static function register()
    {
        if (self::$registered) {
            return;
        }

        spl_autoload_register(array(__CLASS__, 'autoload'), true, false);

        self::$registered = true;
    }

    /**
     * Automatically load a MailRecord class.
     *
     * @param string $class_name Full PHP class name.
     * @return void
     */
    public static function autoload($class_name)
    {
        if (!is_string($class_name) || $class_name === '') {
            return;
        }

        // Ignore classes outside our namespace.
        if (strpos($class_name, self::$prefix) !== 0) {
            return;
        }

        // Remove the MailRecord namespace prefix.
        $relative_class = substr($class_name, strlen(self::$prefix));

        // Only allow normal PHP namespace/class name segments.
        if (
            $relative_class === ''
            || !preg_match(
                '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/',
                $relative_class
            )
        ) {
            return;
        }

        // Convert namespace separators into folder separators.
        $file_path = dirname(__DIR__)
            . DIRECTORY_SEPARATOR
            . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class)
            . '.php';

        // Load only an existing regular file.
        if (is_file($file_path)) {
            require_once $file_path;
        }
    }
}