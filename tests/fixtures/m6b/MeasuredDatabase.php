<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\DBAL\Parts\BasePart;

final class MeasuredDatabase extends DB
{
    public ?Closure $afterFence = null;
    public ?Closure $beforeCommit = null;
    private ?int $transactionStart = null;
    private array $measurements = [];

    public function resetMeasurements(): void
    {
        $this->measurements = [
            'transactions_ms' => [], 'statements' => 0, 'scan_queries' => 0, 'scan_rows' => 0,
            'scan_sql_ms' => 0.0, 'staged_at_ns' => null, 'first_mapping_at_ns' => null,
            'spool_bytes' => 0, 'fenced_at_ns' => null, 'last_commit_at_ns' => null,
        ];
    }

    public function measurements(): array
    {
        return $this->measurements;
    }

    public function beginTransaction(): void
    {
        parent::beginTransaction();
        $this->transactionStart = hrtime(true);
    }

    public function commit(): void
    {
        if ($this->beforeCommit !== null) {
            ($this->beforeCommit)();
        }
        parent::commit();
        $this->endMeasurement();
        $this->measurements['last_commit_at_ns'] = hrtime(true);
    }

    public function rollBack(): void
    {
        try {
            parent::rollBack();
        } finally {
            $this->endMeasurement();
        }
    }

    private function endMeasurement(): void
    {
        if ($this->transactionStart !== null) {
            $this->measurements['transactions_ms'][] = (hrtime(true) - $this->transactionStart) / 1e6;
            $this->transactionStart = null;
        }
    }

    public function doQuery(BasePart|string $query): true|mysqli_result
    {
        $started = hrtime(true);
        $result = parent::doQuery($query);
        ++$this->measurements['statements'];
        if (is_string($query) && str_starts_with($query, 'SELECT n.id AS items_id,')) {
            ++$this->measurements['scan_queries'];
            $this->measurements['scan_rows'] += $result->num_rows;
            $this->measurements['scan_sql_ms'] += (hrtime(true) - $started) / 1e6;
        }
        if (is_string($query) && str_starts_with($query, 'SHOW FULL COLUMNS FROM `glpi_plugin_customnumbering_references`')) {
            $this->measurements['staged_at_ns'] ??= hrtime(true);
            foreach (get_resources('stream') as $resource) {
                $stream = stream_get_meta_data($resource)['uri'] ?? '';
                if (str_starts_with($stream, sys_get_temp_dir() . DIRECTORY_SEPARATOR)) {
                    $this->measurements['spool_bytes'] = max((int) fstat($resource)['size'], $this->measurements['spool_bytes']);
                }
            }
        }
        if ($this->transactionStart !== null && $this->afterFence !== null && is_string($query)
            && ((str_starts_with($query, 'SELECT name, rights FROM glpi_profilerights')
                 || str_starts_with($query, 'SELECT u.id FROM glpi_users'))
                && str_ends_with($query, ' FOR UPDATE'))) {
            // The production writers reach these grant queries after the native and sequence locks.
            $this->measurements['fenced_at_ns'] = hrtime(true);
            $release = $this->afterFence;
            $this->afterFence = null;
            $release();
        }
        return $result;
    }

    public function insert($table, $params)
    {
        if ($table === \GlpiPlugin\Customnumbering\StorageSchema::RESET_MAPPINGS) {
            $this->measurements['first_mapping_at_ns'] ??= hrtime(true);
        }
        return parent::insert($table, $params);
    }

    public function executeStatement(mysqli_stmt $stmt, ?array $params = null, ?array $types = null): void
    {
        parent::executeStatement($stmt, $params, $types);
        ++$this->measurements['statements'];
    }
}
