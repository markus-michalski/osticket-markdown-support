<?php

/**
 * Markdown Support Plugin for osTicket 1.18.0–1.18.5
 *
 * Adds Markdown formatting support for ticket threads. Entries are stored as HTML, so
 * osTicket can show them itself, and their Markdown source in a table of the plugin.
 *
 * Features:
 * - Markdown-to-HTML rendering with Parsedown
 * - 2-layer XSS protection (Parsedown SafeMode + Format::safe_html())
 * - Entries can be edited in Markdown
 *
 * Architecture:
 * - ConfigCache: Singleton for config caching (solves Signal callback issue)
 * - EntryMigration: Converts entries of versions up to 2.3.0
 * - CorePatcher: Keeps these entries readable until they are migrated
 * - EntryStorage, MarkdownSources: Write entries and their Markdown source
 * - AssetInjector: CSS/JS injection into pages
 * - LegacyFiles: Removes files and rules of earlier versions
 * - PreviewController: Live preview in osTicket's ajax.php
 * - EditDialog: Markdown source in osTicket's dialog for editing entries
 * - ThreadEntryHandler: Signal handlers for thread entries
 */

// Only include osTicket classes if they exist (not in test environment)
if (defined('INCLUDE_DIR') && file_exists(INCLUDE_DIR . 'class.plugin.php')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

// Load the service classes. This file, config.php and the files used by the fallback have to
// work with PHP 7.4 (checked in CI): older PHP versions get a message, not a fatal error.
MarkdownConfig::getMissingRequirement();

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Core\CorePatcher;
use MarkdownSupport\Asset\AssetInjector;
use MarkdownSupport\Asset\LegacyFiles;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Http\EditDialog;
use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Http\PreviewController;
use MarkdownSupport\Storage\EntryMigration;
use MarkdownSupport\Storage\EntryStorage;
use MarkdownSupport\Storage\MarkdownSources;

/**
 * Main plugin class
 *
 * Coordinates all plugin components and handles osTicket lifecycle events.
 * Uses dependency injection pattern for better testability.
 */
class MarkdownPlugin extends Plugin
{
    /** @var string Configuration class name */
    public $config_class = 'MarkdownConfig';

    /** @var CorePatcher|null Core patcher instance */
    private ?CorePatcher $corePatcher = null;

    /** @var AssetInjector|null Asset injector instance */
    private ?AssetInjector $assetInjector = null;

    /** @var ThreadEntryHandler|null Thread entry handler instance */
    private ?ThreadEntryHandler $threadEntryHandler = null;

    /** @var MarkdownPostProcessor|null POST pre-processor for email fix */
    private ?MarkdownPostProcessor $postProcessor = null;

    /** @var MarkdownSources|null Markdown sources of the entries, null before prepare() */
    private ?MarkdownSources $sources = null;

    /** @var EntryStorage|null Writes Markdown to entries */
    private ?EntryStorage $entryStorage = null;

    /** @var bool Whether no entry of an earlier version is left that osTicket cannot show itself */
    private bool $isMigrated = false;

    /** @var string[] Files of earlier versions that could not be cleaned up */
    private array $remainingLegacyFiles = [];

    /**
     * Only one instance of this plugin makes sense
     */
    public function isSingleton(): bool
    {
        return true;
    }

    /**
     * Called by osTicket on each request, even if the plugin is disabled
     *
     * Entries of earlier versions have to stay readable in that case, too.
     */
    public function init(): void
    {
        $this->prepare();

        Signal::connect('model.deleted', [$this, 'onModelDeleted'], 'Plugin');
        // Also if the plugin is disabled: texts of deleted tickets must not remain
        Signal::connect('cron', [$this, 'onCron']);

        if (!$this->isMigrated && self::hasDependencies()) {
            Signal::connect('threadentry.created', [$this->threadEntryHandler, 'keepSourceOfEditedEntry']);
        }
    }

    /**
     * Bootstrap plugin - called when osTicket initializes an active instance
     */
    public function bootstrap(): void
    {
        // Not logged by init(), which also runs if the plugin is disabled
        if (!self::hasDependencies()) {
            error_log('[Markdown-Support] ' . MarkdownConfig::describeMissingRequirement()
                . ' The plugin stays inactive.');
            return;
        }

        $this->prepare();
        $this->checkVersion();
        $this->populateConfigCache();

        if (!$this->isEnabled()) {
            return;
        }

        $this->preprocessMarkdownPost();
        $this->registerSignalHandlers();
        $this->setupAssetInjection();
        $this->setupEditDialog();
    }

    /**
     * Create the services, clean up after earlier versions and migrate their entries
     */
    private function prepare(): void
    {
        if ($this->sources !== null) {
            return;
        }

        if (self::hasDependencies()) {
            $this->sources = new MarkdownSources();
            $this->initializeServices();
            $this->remainingLegacyFiles = (new LegacyFiles(__DIR__, dirname($this->getIncludeDir())))->remove();
        } else {
            require_once __DIR__ . '/src/File/AtomicFile.php';
            require_once __DIR__ . '/src/Core/CorePatcher.php';
            require_once __DIR__ . '/src/Storage/MarkdownSources.php';
            $this->sources = new MarkdownSources();
            $this->corePatcher = new CorePatcher($this->getIncludeDir());
        }

        $this->migrateEntries();
    }

    /**
     * Migrate the entries of versions up to 2.3.0, which osTicket cannot show itself
     *
     * While entries are left, osTicket needs the case in class.thread.php and the class that
     * it uses: without them, a ticket with such an entry does not open. So both may only be
     * removed after the last entry.
     */
    private function migrateEntries(): void
    {
        if ($this->sources->isMigrated()) {
            // An earlier version was installed again and can have saved entries in its format
            $this->isMigrated = !$this->corePatcher->isPatched();
            if (!$this->isMigrated) {
                $this->corePatcher->extendThreadEntryTypes();
                $this->registerMarkdownBodyClass();
            }
            return;
        }

        // Without Parsedown, the entries wait for the dependencies
        $this->isMigrated = self::hasDependencies()
            ? (new EntryMigration($this->sources, $this->entryStorage))->run(EditDialog::getEntryId())
            : $this->sources->finishMigration();

        $this->isMigrated ? $this->corePatcher->removePatch() : $this->extendCoreClasses();
    }

    /**
     * Whether the service classes and Parsedown can be used
     */
    private static function hasDependencies(): bool
    {
        return MarkdownConfig::getMissingRequirement() === null;
    }

    private function getIncludeDir(): string
    {
        return defined('INCLUDE_DIR') ? rtrim(INCLUDE_DIR, '/') : __DIR__ . '/mocks';
    }

    /**
     * Initialize service instances
     */
    private function initializeServices(): void
    {
        $pluginUrl = $this->getPluginUrl();

        $this->corePatcher = new CorePatcher($this->getIncludeDir());
        // osTicket loads its own configuration after the plugins
        $isRichTextEnabled = static function (): bool {
            return !class_exists('OsticketConfig') || (bool) (new \OsticketConfig())->isRichTextEnabled();
        };
        $this->assetInjector = new AssetInjector(
            $pluginUrl,
            ConfigCache::getInstance(),
            static function (string $text): string {
                [$translate] = \MarkdownConfig::translate();
                return (string) $translate($text);
            },
            $isRichTextEnabled
        );
        $this->entryStorage = new EntryStorage($this->sources);
        $this->postProcessor = new MarkdownPostProcessor($isRichTextEnabled, $this->entryStorage);
        $this->threadEntryHandler = new ThreadEntryHandler(
            ConfigCache::getInstance(),
            $this->createMarkdownDetector(),
            $this->postProcessor,
            $this->entryStorage
        );
    }

    /**
     * Populate config cache for Signal callbacks
     *
     * Signal callbacks receive new plugin instances without proper config.
     * We cache config values statically to work around this osTicket limitation.
     */
    private function populateConfigCache(): void
    {
        $config = $this->getConfig();

        ConfigCache::getInstance()->populate([
            'default_format' => $config->get('default_format') ?? 'markdown',
            'allow_format_switch' => $config->get('allow_format_switch') ?? true,
            'show_toolbar' => $config->get('show_toolbar') ?? true,
            'installed_version' => $config->get('installed_version') ?? '',
            'auto_convert_to_markdown' => $config->get('auto_convert_to_markdown') ?? false,
            'auto_detect_threshold' => \MarkdownDetector::DEFAULT_THRESHOLD,
        ]);
    }

    /**
     * Check if plugin is enabled
     */
    private function isEnabled(): bool
    {
        return (bool) $this->getConfig()->get('enabled');
    }

    /**
     * Let osTicket show entries with the format "markdown"
     */
    private function extendCoreClasses(): void
    {
        // Add 'markdown' to ThreadEntryBody::$types via Reflection
        $this->corePatcher->extendThreadEntryTypes();

        // Load MarkdownThreadEntryBody class
        $this->registerMarkdownBodyClass();

        // Patch class.thread.php for fromFormattedText() support. Earlier versions have already done
        // that, so the lock is rarely needed: another request can finish the migration and remove
        // the case at the same time. A migration ends in less than 5 seconds.
        if ($this->corePatcher->isPatched()) {
            return;
        }
        $isLocked = $this->sources->lock(5);
        if (!$this->sources->isMigrated()) {
            $this->corePatcher->patchFromFormattedText();
        }
        if ($isLocked) {
            $this->sources->unlock();
        }
    }

    /**
     * Register Signal handlers
     */
    private function registerSignalHandlers(): void
    {
        // Asset injection when viewing tickets
        Signal::connect('object.view', [$this, 'onObjectView']);

        // Source and format of messages from API requests
        Signal::connect('ticket.create.before', [$this, 'onTicketCreateBefore']);

        // Markdown source and format after thread entry creation
        Signal::connect('threadentry.created', [$this, 'onThreadEntryCreated']);

        // Live preview for agents and clients
        Signal::connect('ajax.scp', static function ($dispatcher): void {
            self::addPreviewRoute($dispatcher, 'forAgent');
        });
        Signal::connect('ajax.client', static function ($dispatcher): void {
            self::addPreviewRoute($dispatcher, 'forClient');
        });
    }

    private static function addPreviewRoute(object $dispatcher, string $method): void
    {
        $dispatcher->append(url_post('^/' . PreviewController::ROUTE . '$', [new PreviewController(), $method]));
    }

    /**
     * Setup asset injection via output buffering
     */
    private function setupAssetInjection(): void
    {
        // Skip AJAX requests
        if ($this->assetInjector->isAjaxRequest()) {
            return;
        }

        // Only inject on editor pages
        if ($this->assetInjector->isEditorPage()) {
            ob_start([$this->assetInjector, 'injectAssetsIntoOutput']);
        }
    }

    /**
     * Show the Markdown source when an entry is edited
     */
    private function setupEditDialog(): void
    {
        $entryId = EditDialog::getEntryId();
        $source = $entryId === null ? null : $this->sources->find($entryId);
        if ($source === null) {
            return;
        }

        ob_start(static function (string $html) use ($source): string {
            return EditDialog::insertSource($html, $source);
        });
    }

    /**
     * Pre-process Markdown POST data.
     *
     * Converts Markdown to HTML in $_POST, which osTicket stores and sends by email.
     * A shutdown function saves the Markdown source.
     */
    private function preprocessMarkdownPost(): void
    {
        $entryId = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? EditDialog::getEntryId() : null;
        if ($entryId !== null) {
            if (!$this->isMigrated && (new EntryMigration($this->sources, $this->entryStorage))->isPending($entryId)) {
                // osTicket renders the source, see ThreadEntryHandler::keepSourceOfEditedEntry()
                unset($_POST['format']);
            } elseif (!isset($_POST['format']) && $this->sources->find($entryId) !== null) {
                // Dialogs opened before the migration contain the source, but not its format
                $_POST['format'] = ['body' => 'markdown'];
            }
        }

        $this->postProcessor->preProcess();
    }

    /**
     * Store the current version, which is part of the asset URLs
     */
    private function checkVersion(): void
    {
        $pluginFile = $this->getPluginPhpPath();

        if (!file_exists($pluginFile)) {
            return;
        }

        $pluginInfo = include($pluginFile);
        $currentVersion = $pluginInfo['version'] ?? '0.0.0';
        $installedVersion = $this->getConfig()->get('installed_version') ?? '';

        if (!$installedVersion || version_compare($installedVersion, $currentVersion, '<')) {
            $this->getConfig()->set('installed_version', $currentVersion);

            foreach ($this->remainingLegacyFiles as $file) {
                error_log('[Markdown-Support] Cannot clean up, please check the upgrade notes in README.md: ' . $file);
            }
        }
    }

    /**
     * Register MarkdownThreadEntryBody class
     */
    private function registerMarkdownBodyClass(): void
    {
        $bodyFile = __DIR__ . (self::hasDependencies() ? '/markdown-body.php' : '/markdown-body-fallback.php');

        if (!file_exists($bodyFile)) {
            error_log('[Markdown-Support] Warning: ' . basename($bodyFile) . ' not found');
            return;
        }

        require_once $bodyFile;
    }

    /**
     * Create MarkdownDetector instance for auto-detection
     */
    private function createMarkdownDetector(): ?object
    {
        $detectorFile = __DIR__ . '/MarkdownDetector.php';

        if (!file_exists($detectorFile)) {
            return null;
        }

        require_once $detectorFile;

        if (!class_exists('MarkdownDetector')) {
            return null;
        }

        return new \MarkdownDetector();
    }

    /**
     * Get path to plugin.php
     */
    private function getPluginPhpPath(): string
    {
        if (defined('INCLUDE_DIR')) {
            return INCLUDE_DIR . 'plugins/' . basename(__DIR__) . '/plugin.php';
        }

        return __DIR__ . '/plugin.php';
    }

    /**
     * Get plugin base URL
     */
    public function getPluginUrl(): string
    {
        $pluginDir = basename(__DIR__);
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : '/';

        return $rootPath . 'include/plugins/' . $pluginDir;
    }

    // =========================================================================
    // Plugin Lifecycle Methods (called by osTicket)
    // =========================================================================

    /**
     * Called when plugin is enabled in admin panel
     */
    public function enable()
    {
        $errors = [];

        // Auto-create instance for singleton plugin
        if ($this->isSingleton() && $this->getNumInstances() === 0) {
            $vars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance',
            ];

            if (!$this->addInstance($vars, $errors)) {
                error_log(sprintf(
                    '[Markdown-Support] Failed to auto-create instance: %s',
                    json_encode($errors)
                ));
                return $errors;
            }
        }

        // Save current version
        $pluginFile = $this->getPluginPhpPath();
        if (file_exists($pluginFile)) {
            $pluginInfo = include($pluginFile);
            $this->getConfig()->set('installed_version', $pluginInfo['version'] ?? '1.0.0');
        }

        return empty($errors) ? true : $errors;
    }

    /**
     * Clean up when this plugin is deleted in the admin panel
     *
     * osTicket does not call uninstall methods of the plugin class then.
     * Entries stay HTML, only the sources are removed. Entries that are not migrated yet
     * become text entries, because osTicket cannot open them without the plugin.
     *
     * @param object $model The deleted plugin
     */
    public function onModelDeleted($model): void
    {
        if (!($model instanceof Plugin) || (int) $model->getId() !== (int) $this->getId()) {
            return;
        }

        $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET format = ' . db_input('text')
            . ' WHERE format = ' . db_input('markdown');

        if (!db_query($sql)) {
            error_log('[Markdown-Support] Failed to convert Markdown entries to text entries');
            return;
        }

        $this->corePatcher->removePatch();
        $this->sources->drop();
    }

    // =========================================================================
    // Signal Handlers
    // =========================================================================

    /**
     * Signal handler for cron
     */
    public function onCron(): void
    {
        if (!$this->sources->isMigrated()) {
            return;
        }

        // An earlier version was installed again, or a request was still running during the update
        $hasEntries = $this->sources->findNewUnmigratedEntries();
        if ($hasEntries) {
            $this->sources->setMigrated(false);
        }
        // The case is also needed if the query failed
        if ($hasEntries !== false) {
            return;
        }

        $this->corePatcher->removePatch();
        $this->sources->removeOrphans();
    }

    /**
     * Signal handler for object.view
     *
     * Injects Markdown editor assets when viewing tickets.
     *
     * @param object $object The object being viewed (Ticket, Task, etc.)
     */
    public function onObjectView($object): void
    {
        if (!($object instanceof Ticket)) {
            return;
        }

        $this->assetInjector->injectAssets();
    }

    /**
     * Signal handler for ticket.create.before
     *
     * @param mixed $object Always null
     * @param mixed $vars Ticket data
     */
    public function onTicketCreateBefore($object, $vars): void
    {
        $this->threadEntryHandler->onTicketCreateBefore($object, $vars);
    }

    /**
     * Signal handler for threadentry.created
     *
     * Delegates to ThreadEntryHandler for format detection and correction.
     *
     * @param object $entry The created thread entry
     */
    public function onThreadEntryCreated($entry): void
    {
        $this->threadEntryHandler->onThreadEntryCreated($entry);
    }
}
