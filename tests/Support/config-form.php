<?php

/**
 * Submits the plugin configuration to the form classes of a real osTicket
 *
 * Runs in its own process, because the mocks declare the same classes. Uses the form for a
 * new instance, which needs no database.
 *
 * Usage: php config-form.php <osTicket directory> <locale> [<selected checkbox> ...]
 */

declare(strict_types=1);

[, $osTicket, $locale] = $argv;

define('INCLUDE_DIR', $osTicket . '/include/');
define('CONFIG_TABLE', 'support_config');
define('SECRET_SALT', 'test');

/**
 * No language, because osTicket would look for translations of the labels in the database
 */
class Internationalization
{
    public static function getCurrentLanguage()
    {
        return '';
    }
}

set_include_path(INCLUDE_DIR . PATH_SEPARATOR . INCLUDE_DIR . 'pear/');
// osTicket itself runs without notices
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
require INCLUDE_DIR . 'class.format.php';
require INCLUDE_DIR . 'class.translation.php';
require INCLUDE_DIR . 'class.forms.php';
require __DIR__ . '/../../config.php';

TextDomain::$current_locale = $locale;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['name' => 'Markdown Support', '_field-checkboxes' => array_slice($argv, 3)];

$form = (new MarkdownConfig(null))->getForm($_POST);
$valid = $form->isValid();

$options = [];
ob_start();
require INCLUDE_DIR . 'staff/templates/simple-form.tmpl.php';
$html = ob_get_clean();

echo json_encode(['valid' => $valid, 'html' => $html], JSON_THROW_ON_ERROR);
