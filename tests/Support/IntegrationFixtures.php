<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Tests\Support;

use Closure;
use RuntimeException;

/**
 * Own records created for a single integration test.
 */
final class IntegrationFixtures
{
    private array $resources = [];
    private array $collections = [];
    private array $fields = [];
    private array $users = [];
    private array $groups = [];
    private array $cleanup = [];
    private array $settings = [];
    private array|false $current_user;

    /**
     * Capture the current user and any globals the test will change.
     *
     * @param list<string> $settings Global names to restore during cleanup.
     */
    public function __construct(private array $setting_names = [])
    {
        foreach ($setting_names as $name) {
            if (array_key_exists($name, $GLOBALS)) {
                $this->settings[$name] = $GLOBALS[$name];
            }
        }
        $user = (int) ($GLOBALS['userref'] ?? 0);
        $this->current_user = $user > 0 ? get_user($user) : false;
    }

    /**
     * Create and track a resource using the normal creation helper.
     *
     * @param mixed ...$arguments Arguments for create_resource().
     * @return int Resource reference.
     */
    public function resource(mixed ...$arguments): int
    {
        $ref = create_resource(...$arguments);
        if (!is_int($ref) || $ref <= 0) {
            throw new RuntimeException('Could not create a resource fixture.');
        }
        $this->resources[] = $ref;
        return $ref;
    }

    /**
     * Track a resource created by the operation being tested.
     *
     * @param int $ref Resource reference.
     * @return int The same resource reference.
     */
    public function trackResource(int $ref): int
    {
        $this->resources[] = $ref;
        return $ref;
    }

    /**
     * Create and track a collection using the normal creation helper.
     *
     * @param mixed ...$arguments Arguments for create_collection().
     * @return int Collection reference.
     */
    public function collection(mixed ...$arguments): int
    {
        $ref = create_collection(...$arguments);
        if (!is_int($ref) || $ref <= 0) {
            throw new RuntimeException('Could not create a collection fixture.');
        }
        $this->collections[] = $ref;
        return $ref;
    }

    /**
     * Track a collection created by the operation being tested.
     *
     * @param int $ref Collection reference.
     * @return int The same collection reference.
     */
    public function trackCollection(int $ref): int
    {
        $this->collections[] = $ref;
        return $ref;
    }

    /**
     * Create and track a metadata field and its test options.
     *
     * @param mixed ...$arguments Arguments for create_resource_type_field().
     * @return int Field reference.
     */
    public function field(mixed ...$arguments): int
    {
        $ref = create_resource_type_field(...$arguments);
        if (!is_int($ref) || $ref <= 0) {
            throw new RuntimeException('Could not create a metadata field fixture.');
        }
        $this->fields[] = $ref;
        return $ref;
    }

    /**
     * Create and track a user and its default collection.
     *
     * @param string $username A unique test username.
     * @param int $group User group reference.
     * @return int User reference.
     */
    public function user(string $username, int $group = 2): int
    {
        $ref = new_user($username, $group);
        if (!is_int($ref) || $ref <= 0) {
            throw new RuntimeException('Could not create a user fixture.');
        }
        return $this->trackUser($ref);
    }

    /**
     * Track a user created by the operation being tested and their default collection.
     * @param int $ref User reference.
     * @return int The same user reference.
     */
    public function trackUser(int $ref): int
    {
        $this->users[] = $ref;
        $user = get_user($ref);
        if (isset($user['current_collection'])) {
            $this->collections[] = (int) $user['current_collection'];
        }
        return $ref;
    }

    /**
     * Create a user group to remove after its fixture users.
     *
     * @param string $name Unique group name.
     * @param string $permissions Comma-separated ResourceSpace permissions.
     * @return int Group reference.
     */
    public function group(string $name, string $permissions): int
    {
        $ref = save_usergroup(0, ['name' => $name, 'permissions' => $permissions]);
        if (!is_int($ref) || $ref <= 0) {
            throw new RuntimeException('Could not create a user group fixture.');
        }
        $this->groups[] = $ref;
        return $ref;
    }

    /**
     * Activate an installed plugin and restore its activation and configuration at cleanup.
     * @param string $name Plugin directory and registration name.
     * @return void
     */
    public function plugin(string $name): void
    {
        $original = ps_query('SELECT inst_version, config, config_json FROM plugins WHERE name = ?', ['s', $name]);
        $this->onCleanup(static function () use ($name, $original): void {
            if ($original === []) {
                ps_query('DELETE FROM plugins WHERE name = ?', ['s', $name]);
            } else {
                ps_query('UPDATE plugins SET inst_version = ?, config = ?, config_json = ? WHERE name = ?', [
                    'd', $original[0]['inst_version'], 's', $original[0]['config'],
                    's', $original[0]['config_json'], 's', $name,
                ]);
            }
            clear_query_cache('plugins');
        });
        if (!is_plugin_activated($name) && !activate_plugin($name)) {
            throw new RuntimeException('Could not activate test plugin ' . $name . '.');
        }
    }

    /**
     * Set a system default for this process and subsequent HTTP requests.
     * Restore its saved settings (including edits made through its settings page) on cleanup.
     *
     * @param string $name Core feature identifier.
     * @param bool $enabled Whether to enable the feature for all groups.
     * @return void
     */
    public function systemSwitch(string $name, bool $enabled = true): void
    {
        if (!in_array($name, GROUP_CONFIG_SWITCHES, true)) {
            throw new RuntimeException('Unknown system switch ' . $name . '.');
        }

        $overrides = ps_query(
            'SELECT usergroup, `value` FROM user_preferences WHERE user IS NULL AND usergroup IS NOT NULL AND parameter = ?',
            ['s', $name]
        );
        if ($overrides !== []) {
            $this->onCleanup(static function () use ($name, $overrides): void {
                foreach ($overrides as $row) {
                    set_usergroup_config_option((int) $row['usergroup'], $name, $row['value']);
                }
            });
            ps_query(
                'DELETE FROM user_preferences WHERE user IS NULL AND usergroup IS NOT NULL AND parameter = ?',
                ['s', $name]
            );
            clear_query_cache('preferences');
        }
        $extra = match ($name) {
            'embedslideshow' => ['embedslideshow_max_size'],
            default => [],
        };
        $this->preserveSystemOptions([$name, ...array_column(config_option_fields($name), 1), ...$extra]);
        if (!set_config_option(null, $name, (int) $enabled)) {
            throw new RuntimeException('Could not configure test setting ' . $name . '.');
        }
        $GLOBALS[$name] = $enabled;
    }

    /**
     * Restore the supplied system settings and their runtime values on cleanup.
     *
     * @param string[] $settings Configuration names.
     */
    public function preserveSystemOptions(array $settings): void
    {
        foreach ($settings as $setting) {
            $stored = get_config_option([], $setting, $previous);
            $had_global = array_key_exists($setting, $GLOBALS);
            $runtime_value = $GLOBALS[$setting] ?? null;
            $this->onCleanup(static function () use ($setting, $stored, $previous, $had_global, $runtime_value): void {
                if ($stored) {
                    set_config_option(null, $setting, $previous);
                } else {
                    ps_query(
                        'DELETE FROM user_preferences WHERE user IS NULL AND usergroup IS NULL AND parameter = ?',
                        ['s', $setting]
                    );
                    clear_query_cache('preferences');
                }
                if ($had_global) {
                    $GLOBALS[$setting] = $runtime_value;
                } else {
                    unset($GLOBALS[$setting]);
                }
            });
        }
    }

    /**
     * Set options covered by systemSwitch or preserveSystemOptions.
     *
     * @param array $options Setting names and runtime values.
     * @return bool Whether all settings were saved.
     */
    public function systemOptions(array $options): bool
    {
        foreach ($options as $key => $value) {
            $stored = is_array($value) ? implode(',', $value) : (is_bool($value) ? (int) $value : $value);
            if (!set_config_option(null, $key, $stored)) {
                return false;
            }
            $GLOBALS[$key] = $value;
        }
        return true;
    }

    /**
     * Create a TUS session directory and register its staged file and directory for cleanup.
     *
     * @param string $session Upload session sent to upload_batch.php.
     * @param string $filename Original browser filename.
     * @param int $key Legacy duplicate filename key.
     * @param string $temporary_id Optional upload UUID.
     * @return string Path where the test should write the completed upload.
     * @throws RuntimeException If the staging path cannot be prepared.
     */
    public function tusUploadPath(string $session, string $filename, int $key, string $temporary_id = ''): string
    {
        $root = get_tus_temp_dir();
        $name = get_tus_upload_filename($filename, $temporary_id, $key);
        if ($root === false || $name === false) {
            throw new RuntimeException('Could not resolve the TUS fixture path.');
        }

        $directory = $root . '/tus/upload_' . hash('sha256', $session . $GLOBALS['scramble_key']);
        if (!mkdir($directory, 0700, true)) {
            throw new RuntimeException('Could not create the TUS fixture directory.');
        }

        $path = $directory . '/' . $name;
        $this->onCleanup(static function () use ($path, $directory): void {
            if (is_file($path)) {
                unlink($path);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        });
        return $path;
    }

    /**
     * Create a private filestore in the system temporary directory for external converters.
     * Registers the directory for test uploads, then removes it and restores both settings at cleanup.
     *
     * @return string Absolute filestore path.
     * @throws RuntimeException If the directory cannot be created or removed.
     */
    public function temporaryFilestore(): string
    {
        $directory = sys_get_temp_dir() . '/rs-media-' . generateRandomTestID(16);
        if (!mkdir($directory, 0700)) {
            throw new RuntimeException('Could not create the temporary test filestore.');
        }

        $original_store = $GLOBALS['storagedir'];
        $original_upload_paths = $GLOBALS['valid_upload_paths'];
        $GLOBALS['storagedir'] = $directory;
        $GLOBALS['valid_upload_paths'][] = $directory;
        $this->onCleanup(static function () use ($original_store, $original_upload_paths, $directory): void {
            try {
                // rcRmdir validates the target against the active filestore.
                $GLOBALS['storagedir'] = $directory;
                if (!rcRmdir($directory)) {
                    throw new RuntimeException('Could not remove the temporary test filestore.');
                }
            } finally {
                $GLOBALS['storagedir'] = $original_store;
                $GLOBALS['valid_upload_paths'] = $original_upload_paths;
            }
        });
        return $directory;
    }

    /**
     * Register cleanup for a fixture outside the standard resource, collection, field and user types.
     *
     * @param Closure(): mixed $cleanup Removes the fixture before its parent records are deleted.
     * @return void
     */
    public function onCleanup(Closure $cleanup): void
    {
        $this->cleanup[] = $cleanup;
    }

    /**
     * Restore test settings and remove records in dependency order.
     *
     * @return void
     */
    public function cleanUp(): void
    {
        if (is_array($this->current_user) && ($GLOBALS['userref'] ?? null) !== $this->current_user['ref']) {
            setup_user($this->current_user);
        }
        $this->restoreSettings();

        $deletion_state = $GLOBALS['resource_deletion_state'] ?? null;
        $post = $_POST;
        try {
            $GLOBALS['resource_deletion_state'] = null;
            foreach (array_reverse($this->cleanup) as $cleanup) {
                $cleanup();
            }
            foreach (array_reverse($this->resources) as $ref) {
                if (get_resource_data($ref, false)) {
                    delete_resource($ref);
                }
            }
            foreach (array_reverse($this->collections) as $ref) {
                $collection = get_collection($ref);
                if (!$collection) {
                    continue;
                }
                // Release protection only on tracked fixtures, including users' default collections.
                if ($collection['type'] == COLLECTION_TYPE_REQUEST) {
                    update_collection_type($ref, COLLECTION_TYPE_STANDARD);
                }
                if ($collection['cant_delete']) {
                    save_collection($ref, ['cant_delete' => 0]);
                }
                delete_collection($ref);
            }
            foreach (array_reverse($this->fields) as $ref) {
                if (get_resource_type_field($ref)) {
                    delete_resource_type_field($ref);
                }
            }
            $_POST = ['deleteme' => 'yes'];
            foreach (array_reverse($this->users) as $ref) {
                if (get_user($ref)) {
                    save_user($ref);
                }
            }
            foreach (array_reverse($this->groups) as $ref) {
                if (get_usergroup($ref)) {
                    delete_usergroup($ref);
                }
            }
        } finally {
            $_POST = $post;
            $GLOBALS['resource_deletion_state'] = $deletion_state;
            $this->restoreSettings();
        }
    }

    /**
     * Restore saved globals and remove test globals that did not previously exist.
     *
     * @return void
     */
    private function restoreSettings(): void
    {
        foreach ($this->setting_names as $name) {
            unset($GLOBALS[$name]);
        }
        foreach ($this->settings as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }
}
