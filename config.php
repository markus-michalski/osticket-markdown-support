<?php

// Only include osTicket classes if they exist (not in test environment)
if (defined('INCLUDE_DIR') && file_exists(INCLUDE_DIR . 'class.plugin.php')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

/**
 * Markdown Support Plugin Configuration
 *
 * Configuration options for the Markdown Support plugin, allowing admins
 * to control Markdown functionality and behavior.
 */
class MarkdownConfig extends PluginConfig
{
    // The renderer overrides internal methods of this version, see composer.json
    const MIN_PARSEDOWN = '1.8.0';
    const UNSUPPORTED_PARSEDOWN = '1.9';

    /**
     * Translate strings (for i18n support)
     *
     * @param string $plugin Plugin identifier
     * @return array Translation functions
     */
    public static function translate($plugin = 'markdown-support')
    {
        if (!method_exists('Plugin', 'translate')) {
            return array(
                function ($x) {
                    return $x;
                },
                function ($x, $y, $n) {
                    return $n != 1 ? $y : $x;
                },
            );
        }
        /** @disregard P1013 (Plugin class may not exist in test environment) */
        return Plugin::translate($plugin);
    }

    /**
     * Build configuration options
     *
     * @return array Configuration fields
     */
    public function getOptions()
    {
        list($__) = self::translate();

        return self::getDependencyNotice($__) + array(
            // Main enable/disable toggle
            'enabled' => new BooleanField(array(
                'id' => 'enabled',
                'label' => $__('Enable Markdown Support'),
                'configuration' => array(
                    'desc' => $__('When enabled, Markdown formatting will be available for ticket threads. Entries are stored as HTML together with their Markdown source.')
                ),
                'default' => true
            )),

            // Default format for new thread entries
            'default_format' => new ChoiceField(array(
                'id' => 'default_format',
                'label' => $__('Default Thread Entry Format'),
                'configuration' => array(
                    'desc' => $__('Default format for new thread entries when replying to tickets. Users can switch between Markdown and HTML (WYSIWYG) using the editor dropdown.'),
                ),
                'choices' => array(
                    'html' => $__('HTML (WYSIWYG)'),
                    'markdown' => $__('Markdown')
                ),
                'default' => 'markdown'
            )),

            // Allow format switching in editor
            'allow_format_switch' => new BooleanField(array(
                'id' => 'allow_format_switch',
                'label' => $__('Allow Format Switching'),
                'configuration' => array(
                    'desc' => $__('Allow users to switch between HTML (WYSIWYG) and Markdown formats in the editor dropdown. If disabled, only the default format will be available.')
                ),
                'default' => true
            )),

            // Auto-convert detected Markdown to markdown type
            'auto_convert_to_markdown' => new BooleanField(array(
                'id' => 'auto_convert_to_markdown',
                'label' => $__('Auto-Convert Markdown Syntax'),
                'configuration' => array(
                    'desc' => $__('Automatically detect and convert Markdown syntax (e.g., # Heading, **bold**) to Markdown format when creating thread entries. This helps ensure proper rendering even if user forgets to select Markdown format.')
                ),
                'default' => false, // Disabled by default for safety
                // osTicket only shows errors of the field, not those of pre_save()
                'validators' => static function ($field, $value) {
                    $enabled = $field->getForm()->getField('enabled')->getClean();
                    $error = self::getAutoConvertError($value, $enabled);
                    if ($error !== null) {
                        $field->addError($error);
                    }
                }
            )),

            // Enable Markdown toolbar buttons
            'show_toolbar' => new BooleanField(array(
                'id' => 'show_toolbar',
                'label' => $__('Show Markdown Toolbar'),
                'configuration' => array(
                    'desc' => $__('Show a toolbar with Markdown formatting buttons (bold, italic, links, etc.) above the editor. This makes it easier for users who are not familiar with Markdown syntax.')
                ),
                'default' => true
            )),

            // Installed version (for auto-update tracking)
            'installed_version' => new TextboxField(array(
                'id' => 'installed_version',
                'label' => $__('Installed Version'),
                'configuration' => array(
                    'desc' => $__('Currently installed version (automatically updated)'),
                    'size' => 10,
                    'length' => 10
                ),
                'default' => '',
                // Read-only field
                'required' => false,
                'disabled' => true
            ))
        );
    }

    /**
     * Load the Composer dependencies if the plugin can run
     *
     * A Git clone does not contain vendor/, and after an update with Git the folder can
     * still contain another version of Parsedown, which does not work with the renderer.
     *
     * @return string|null 'php', 'vendor' or 'parsedown', null if nothing is missing
     */
    public static function getMissingRequirement()
    {
        if (PHP_VERSION_ID < 80200) {
            return 'php';
        }

        $autoloader = __DIR__ . '/vendor/autoload.php';
        if (!is_file($autoloader)) {
            return 'vendor';
        }
        require_once $autoloader;

        return class_exists('Parsedown')
            && version_compare(Parsedown::version, self::MIN_PARSEDOWN, '>=')
            && version_compare(Parsedown::version, self::UNSUPPORTED_PARSEDOWN, '<')
            ? null
            : 'parsedown';
    }

    /**
     * @return string Reason for the PHP error log, empty if nothing is missing
     */
    public static function describeMissingRequirement()
    {
        switch (self::getMissingRequirement()) {
            case 'php':
                return 'PHP 8.2 or newer is required, this is PHP ' . PHP_VERSION . '.';
            case 'vendor':
                return 'vendor/autoload.php not found. Run `composer install --no-dev` in the plugin folder.';
            case 'parsedown':
                // Another plugin can have loaded its own Parsedown
                $found = class_exists('Parsedown')
                    ? (new ReflectionClass('Parsedown'))->getFileName() . ' contains ' . Parsedown::version
                    : 'the class was not found';
                return 'Parsedown 1.8 is required, but ' . $found
                    . '. Run `composer install --no-dev` in the plugin folder.';
            default:
                return '';
        }
    }

    /**
     * Explain why an active plugin does nothing if a requirement is missing
     *
     * @param callable $__ Translation function
     * @return array Notice without a value, empty if nothing is missing
     */
    private static function getDependencyNotice($__)
    {
        $missing = self::getMissingRequirement();
        if ($missing === null) {
            return array();
        }
        if ($missing === 'php') {
            return array(
                'missing_dependencies' => new SectionBreakField(array(
                    'label' => $__('Markdown Support is inactive: the PHP version is too old'),
                    'hint' => $__('The plugin requires PHP 8.2 or newer.')
                ))
            );
        }
        if ($missing === 'parsedown') {
            return array(
                'missing_dependencies' => new SectionBreakField(array(
                    'label' => $__('Markdown Support is inactive: the Parsedown version is not supported'),
                    'hint' => $__('Run "composer install --no-dev" in the plugin folder after each update with Git. The PHP error log contains the path of the loaded version.')
                ))
            );
        }

        return array(
            'missing_dependencies' => new SectionBreakField(array(
                'label' => $__('Markdown Support is inactive: the vendor folder is missing'),
                'hint' => $__('Run "composer install --no-dev" in the plugin folder or install the release ZIP, which contains the folder.')
            ))
        );
    }

    /**
     * Pre-save validation and processing
     *
     * @param array $config Configuration array (by reference)
     * @param array $errors Errors array (by reference)
     * @return bool True if valid
     */
    public function pre_save(&$config = [], &$errors = [])
    {
        // Validate that if auto_convert is enabled, plugin must be enabled
        // Use $config (new values) instead of $this->get() (old values)

        // Get values with fallback to current config
        $auto_convert = isset($config['auto_convert_to_markdown'])
            ? $config['auto_convert_to_markdown']
            : $this->get('auto_convert_to_markdown');

        $enabled = isset($config['enabled'])
            ? $config['enabled']
            : $this->get('enabled');

        $error = self::getAutoConvertError($auto_convert, $enabled);
        if ($error !== null) {
            $errors['auto_convert_to_markdown'] = $error;
            return false;
        }

        return true;
    }

    /**
     * @param mixed $autoConvert Value of the option auto_convert_to_markdown
     * @param mixed $enabled Value of the option enabled
     * @return string|null Translated message, null if the combination is valid
     */
    private static function getAutoConvertError($autoConvert, $enabled)
    {
        if (!$autoConvert || $enabled) {
            return null;
        }

        list($__) = self::translate();
        return $__('Auto-convert requires Markdown Support to be enabled');
    }
}
