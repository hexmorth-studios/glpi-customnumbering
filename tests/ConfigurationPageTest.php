<?php

declare(strict_types=1);

namespace Glpi\Security\ReAuth {
    final class ReAuthManager
    {
        public static bool $prompt = false;

        public static function getInstance(): self
        {
            return new self();
        }

        public function checkReAuthenticationOrRedirect(): void
        {
            if (self::$prompt) {
                throw new \PageRedirect('/reauth');
            }
        }
    }
}

namespace Glpi\Exception\Http {
    final class AccessDeniedHttpException extends \LogicException {}
}

namespace {
    use Glpi\Security\ReAuth\ReAuthManager;

    const UPDATE = 2;
    const READ = 1;
    const PLUGIN_CUSTOMNUMBERING_VERSION = 'test';

    final class Session
    {
        public static bool $allowed = true;
        public static string $message = '';

        public static function checkCentralAccess(): void {}

        public static function haveRight(string $right, int $level): bool
        {
            return self::$allowed && ($right === 'config' || ($right === 'plugin_customnumbering_audit' && $level === READ));
        }

        public static function checkRight(string $right, int $level): void
        {
            if (!self::$allowed) {
                throw new LogicException('Access denied.');
            }
        }

        public static function getLoginUserID(): int
        {
            return 1;
        }

        public static function addMessageAfterRedirect(string $message): void
        {
            self::$message = $message;
        }
    }

    final class ProfileRight
    {
        public static function getProfileRights(int $profile, array $rights): array
        {
            return [$rights[0] => READ];
        }
    }

    final class User
    {
        public static function getTable(): string
        {
            return 'glpi_users';
        }
    }

    final class Profile_User
    {
        public static function getTable(): string
        {
            return 'glpi_profiles_users';
        }
    }

    final class PageRedirect extends LogicException
    {
    }

    final class Html
    {
        public static function convDate(string $date): string
        {
            return substr($date, 0, 10);
        }

        public static function formatNumber(int $number, bool $edit, int $decimals): string
        {
            return number_format($number, $decimals, '.', $_SESSION['glpinumber_format'] ?? ' ');
        }

        public static function header(string ...$args): void
        {
        }

        public static function footer(): void
        {
        }

        public static function redirect(string $url): void
        {
            throw new PageRedirect($url);
        }
    }

    final class Config
    {
        public static string $rightname = 'config';
        public static array $labels = [];

        public static function getConfigurationValues(string $context): array
        {
            return self::$labels;
        }

        public static function getConfigurationValue(string $context, string $key): string
        {
            return self::$labels[$key];
        }

        public static function setConfigurationValues(string $context, array $values): void
        {
            self::$labels = $values;
        }
    }

    final class DBmysql
    {
        public int $saveAttempts = 0;

        public function tableExists(string $table): bool
        {
            return $table === 'glpi_plugin_customnumbering_schema';
        }

        public function beginTransaction(): void {}
        public function commit(): void {}
        public function rollBack(): void {}

        public function getVersionAndServer(): array
        {
            return ['server' => 'MariaDB'];
        }

        public function doQuery(string $query): object
        {
            if (str_starts_with($query, 'SELECT u.id FROM glpi_users ')) {
                return new class {
                    public function fetch_row(): array
                    {
                        return [1];
                    }
                };
            }
            if ($query === 'SELECT @@in_transaction') {
                $this->saveAttempts++;
                throw new RuntimeException('Simulated configuration storage failure.');
            }
            if (preg_match("/WHERE c.record_type = '([^']+)'/", $query, $parts)) {
                $config = $this->request(['FROM' => 'glpi_plugin_customnumbering_configs', 'WHERE' => ['record_type' => $parts[1]]])->current();
                $row = $config === null ? null : $config + [
                    'next_number' => $parts[1] === 'change' ? '10' : $config['start_number'],
                    'active_series_id' => '1', 'config_revision' => '1', 'date_creation' => '2026-01-01',
                    'legacy_backfill_available' => '0', 'reservation_size' => '0', 'assigned' => '0',
                    'issued' => $parts[1] === 'change' ? '1' : '0', 'reserved' => '0', 'skipped' => '0',
                ];
            } else {
                preg_match("/WHERE name = '([^']+)'/", $query, $parts);
                $row = ['value' => Config::$labels[$parts[1]] ?? null];
            }
            return new class($row) {
                public function __construct(private ?array $row) {}
                public function fetch_assoc(): ?array { return $this->row; }
            };
        }

        public function update(string $table, array $values, array $where): bool
        {
            Config::$labels[$where['name']] = $values['value'];
            return true;
        }

        public function insert(string $table, array $values): bool
        {
            return $table === 'glpi_plugin_customnumbering_audit';
        }

        public function request(array $query): ArrayIterator
        {
            $rows = match ($query['FROM']) {
                'glpi_plugin_customnumbering_schema' => [['version' => \GlpiPlugin\Customnumbering\StorageSchema::VERSION, 'phase' => 'ready']],
                'glpi_plugin_customnumbering_settings' => [['value' => Config::$labels[$query['WHERE']['name']] ?? null]],
                'glpi_plugin_customnumbering_configs' => [
                    [
                        'record_type' => 'incident', 'prefix' => 'INC-',
                        'digits' => 18, 'start_number' => 1, 'min_glpi_id' => 1,
                        'is_enabled' => 1, 'numbering_mode' => 'advanced',
                    ],
                    [
                        'record_type' => 'request', 'prefix' => 'REQ-',
                        'digits' => 6, 'start_number' => 1, 'min_glpi_id' => 1,
                        'is_enabled' => 0, 'numbering_mode' => 'new_only',
                    ],
                    [
                        'record_type' => 'change', 'prefix' => 'CHG-',
                        'digits' => 2, 'start_number' => 9, 'min_glpi_id' => 42,
                        'is_enabled' => 0, 'numbering_mode' => 'advanced',
                    ],
                ],
                'glpi_plugin_customnumbering_sequences' => [
                    ['record_type' => 'change', 'next_number' => 10],
                ],
                'glpi_plugin_customnumbering_references' =>
                    $query['WHERE']['record_type'] === 'change' ? [['id' => 1]] : [],
            };

            if (($query['FROM'] ?? '') === 'glpi_plugin_customnumbering_configs' && isset($query['WHERE']['record_type'])) {
                $rows = array_values(array_filter($rows, static fn ($row) => $row['record_type'] === $query['WHERE']['record_type']));
            }
            return new ArrayIterator($rows);
        }

    }

    $check = static function (bool $passed, string $description): void {
        if (!$passed) {
            throw new RuntimeException('FAIL: ' . $description);
        }

        echo "PASS: {$description}\n";
    };

    $input = static function (string $html, string $id): string {
        if (!preg_match('/<input\b[^>]*\bid="' . preg_quote($id, '/') . '"[^>]*>/', $html, $matches)) {
            throw new RuntimeException("Missing input {$id}.");
        }

        return $matches[0];
    };

    // Give the real page its expected directory layout with an empty GLPI bootstrap.
    $tmp = sys_get_temp_dir() . '/cn-config-page-' . bin2hex(random_bytes(8));
    $plugin = $tmp . '/plugins/customnumbering';
    $page = $plugin . '/front/config.php';
    $bootstrap = $tmp . '/inc/includes.php';
    $repository = dirname(__DIR__);
    require_once $repository . '/src/TransactionState.php';

    try {
        if (
            !mkdir($plugin . '/front', 0700, true) ||
            !mkdir($tmp . '/inc', 0700) ||
            file_put_contents($bootstrap, "<?php\n") === false ||
            !copy($repository . '/front/config.php', $page) ||
            !symlink($repository . '/src', $plugin . '/src')
        ) {
            throw new RuntimeException('Cannot prepare the standalone page fixture.');
        }

        $DB = new DBmysql();
        $CFG_GLPI = ['root_doc' => '/glpi'];
        $render = static function (array $post, string $method = 'POST', array $query = []) use ($page): string {
            $_SERVER['REQUEST_METHOD'] = $method;
            $_SERVER['PHP_SELF'] = '/plugins/customnumbering/front/config.php';
            $_POST = $post;
            $_GET = $query;
            ob_start();

            try {
                require $page;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };

        $numbering = [
            'cn_action' => 'save', 'record_type' => 'incident', 'prefix' => 'DRAFT-',
            'digits' => '4', 'start_number' => '25', 'min_glpi_id' => '100', 'numbering_mode' => 'advanced',
        ];
        $invalidWidth = str_repeat('9', 24);
        $invalid = array_replace($numbering, ['prefix' => 'R"<&', 'digits' => $invalidWidth]);
        $html = $render($invalid);
        $check(
            str_contains($html, 'Invalid number of digits.') &&
            str_contains($input($html, 'cn-incident-prefix'), 'value="R&quot;&lt;&amp;"') &&
            str_contains($input($html, 'cn-incident-digits'), 'value="' . $invalidWidth . '"') &&
            str_contains($input($html, 'cn-incident-start'), 'value="25"') &&
            str_contains($input($html, 'cn-incident-minimum'), 'value="100"') &&
            !str_contains($input($html, 'cn-incident-enabled'), ' checked') &&
            $DB->saveAttempts === 0,
            'Rejected numbering save retains and escapes the submitted editable fields'
        );
        $check(
            str_contains($input($render([], 'GET', ['type' => 'request']), 'cn-request-prefix'), 'value="REQ-"') &&
            !str_contains($html, 'id="cn-ticket-column-label"') &&
            str_contains($input($render([], 'GET', ['panel' => 'reference-columns']), 'cn-ticket-column-label'), 'value="Ticket #"'),
            'Other forms continue to show their own values'
        );
        foreach ([',' => '999,999,999,999,999,999', ' ' => '999 999 999 999 999 999', '' => '999999999999999999'] as $separator => $capacity) {
            $_SESSION['glpinumber_format'] = $separator;
            $check(str_contains($render([], 'GET'), "cn-stat-numeric\">$capacity</span>"), 'Capacity honours GLPI grouping at full integer precision');
        }

        $minimum = $input($render([], 'GET', ['type' => 'request']), 'cn-request-minimum');
        $check(str_contains($minimum, 'value="1" readonly') && str_contains($minimum, 'name="min_glpi_id"'),
            'The editable non-Advanced series displays its inactive saved minimum');

        $html = $render(array_replace($numbering, ['record_type' => 'request', 'enabled' => '1']));
        $check(
            str_contains($html, 'Unable to save configuration.') &&
            str_contains($input($html, 'cn-request-prefix'), 'value="DRAFT-"') &&
            str_contains($input($html, 'cn-request-enabled'), ' checked') &&
            $DB->saveAttempts === 1,
            'A storage rejection retains the form and its checked switch'
        );

        $html = $render(array_replace($numbering, ['record_type' => 'change', 'enabled' => '1']));
        $check(
            str_contains($input($html, 'cn-change-prefix'), 'value="CHG-" readonly') &&
            str_contains($input($html, 'cn-change-digits'), 'value="2" readonly') &&
            str_contains($input($html, 'cn-change-start'), 'value="9" readonly') &&
            str_contains($input($html, 'cn-change-minimum'), 'value="42" readonly') &&
            str_contains($input($html, 'cn-change-enabled'), ' checked') &&
            str_contains($html, 'data-saved-next="10"') && str_contains($html, 'Locked'),
            'Locked fields and the next counter use stored values while the switch is retained'
        );

        $html = $render(array_replace($numbering, ['prefix' => ['invalid'], 'enabled' => ['1']]));
        $check(
            str_contains($html, 'Missing or invalid configuration field.') &&
            str_contains($input($html, 'cn-incident-prefix'), 'value="INC-"') &&
            str_contains($input($html, 'cn-incident-start'), 'value="25"') &&
            str_contains($input($html, 'cn-incident-enabled'), ' checked') &&
            $DB->saveAttempts === 2,
            'Malformed fields use stored values without losing other submitted fields'
        );

        $html = $render(array_replace($numbering, ['record_type' => ['incident']]));
        $check(
            str_contains($html, 'Missing or invalid configuration field.') &&
            str_contains($input($html, 'cn-incident-prefix'), 'value="INC-"') &&
            str_contains($input($render([], 'GET', ['type' => 'request']), 'cn-request-prefix'), 'value="REQ-"'),
            'A malformed record type cannot populate a numbering form'
        );

        $labels = [
            'cn_action' => 'save_label', 'ticket_column_label' => 'Service Desk &',
            'change_column_label' => 'C"<&', 'problem_column_label' => '',
        ];
        $html = $render($labels);
        $check(
            str_contains($html, 'Reference column label must contain') &&
            str_contains($input($html, 'cn-ticket-column-label'), 'value="Service Desk &amp;"') &&
            str_contains($input($html, 'cn-change-column-label'), 'value="C&quot;&lt;&amp;"') &&
            str_contains($input($html, 'cn-problem-column-label'), 'value=""') &&
            Config::$labels === [],
            'A rejected column-label save retains edited and empty fields without persisting them'
        );

        $corrected = array_replace($labels, [
            'change_column_label' => 'Change Reference',
            'problem_column_label' => 'Problem Reference',
        ]);
        ReAuthManager::$prompt = true;
        foreach (['GET', 'POST'] as $method) {
            try {
                $render($method === 'GET' ? [] : $corrected, $method);
                throw new RuntimeException('Sensitive request continued without re-authentication.');
            } catch (PageRedirect $redirect) {
                $check(
                    $redirect->getMessage() === '/reauth' && Config::$labels === [],
                    "$method requires native re-authentication before configuration access"
                );
            }
        }

        $_SESSION['glpiactiveprofile']['id'] = 1;
        try {
            $render([], 'GET', ['tab' => 'audit']);
            throw new RuntimeException('Audit access continued without re-authentication.');
        } catch (PageRedirect $redirect) {
            $check($redirect->getMessage() === '/reauth', 'Audit readers must re-authenticate before viewing logs');
        }
        unset($_SESSION['glpiactiveprofile']);

        Session::$allowed = false;
        try {
            $render($corrected);
            throw new RuntimeException('Unauthorized save was accepted.');
        } catch (LogicException $error) {
            $check($error instanceof \Glpi\Exception\Http\AccessDeniedHttpException && Config::$labels === [],
                'Unauthorized submissions are rejected before saving');
        }
        Session::$allowed = true;
        ReAuthManager::$prompt = false;

        try {
            $render($corrected);
            throw new RuntimeException('Successful save did not redirect.');
        } catch (PageRedirect $redirect) {
            $check(
                $redirect->getMessage() === '/glpi/plugins/customnumbering/front/config.php?panel=reference-columns&type=incident' &&
                Session::$message === 'Reference column names saved successfully.' &&
                Config::$labels['change_column_label'] === 'Change Reference',
                'Corrected submission still saves and redirects'
            );
        }
        $html = $render($invalid, 'GET', ['panel' => 'reference-columns']);
        $check(
            !str_contains($html, 'role="alert"') &&
            !str_contains($html, 'id="cn-incident-prefix"') &&
            str_contains($input($html, 'cn-change-column-label'), 'value="Change Reference"'),
            'A fresh GET renders current settings'
        );
    } finally {
        foreach ([$plugin . '/src', $page, $bootstrap] as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        foreach ([$plugin . '/front', $plugin, $tmp . '/plugins', $tmp . '/inc', $tmp] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}
