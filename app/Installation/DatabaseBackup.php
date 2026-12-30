<?php

namespace App\Installation;

use PDO;
use Pdo\Mysql;
use RuntimeException;

/**
 * Backup of the app's own tables as an SQL file, for hosts without mysqldump. Plain PHP without Laravel.
 *
 * Every statement is on one line of its own, so restoring doesn't need an SQL parser.
 */
final class DatabaseBackup
{
    private const END = '-- complete';

    /** Not worth keeping, only the empty tables are saved */
    private const WITHOUT_ROWS = ['cache', 'cache_locks'];

    public function __construct(private readonly PDO $pdo) {}

    /** @param  array<string, string>  $env */
    public static function connect(array $env): self
    {
        $server = ($env['DB_SOCKET'] ?? '') !== '' ? "unix_socket={$env['DB_SOCKET']}" : "host={$env['DB_HOST']};port={$env['DB_PORT']}";

        return new self(new PDO("mysql:{$server};dbname={$env['DB_DATABASE']};charset=utf8mb4", $env['DB_USERNAME'], $env['DB_PASSWORD'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]));
    }

    /**
     * Names of the tables that belong to a version. Other apps may share the database.
     *
     * @return list<string>
     */
    public static function tablesOf(string $release): array
    {
        $tables = ['migrations'];
        foreach (glob("{$release}/database/migrations/*.php") ?: [] as $file) {
            preg_match_all("/Schema::(?:create|rename)\('(\w+)'(?:, '(\w+)')?/", (string) file_get_contents($file), $match);
            array_push($tables, ...$match[1], ...array_filter($match[2]));
        }

        return array_values(array_unique($tables));
    }

    /** @param  list<string>  $tables */
    public function save(string $file, array $tables): void
    {
        $out = gzopen($file.'.part', 'wb6') ?: throw new RuntimeException("{$file} could not be written.");
        chmod($file.'.part', 0600);
        $write = function (string $line) use ($out, $file) {
            if (gzwrite($out, $line."\n") !== strlen($line) + 1) {
                throw new RuntimeException("{$file} could not be written.");
            }
        };

        foreach ($this->existing($tables) as $table) {
            $create = $this->pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
            $write(preg_replace('/\s*\R\s*/', ' ', $create).';');
            if (in_array($table, self::WITHOUT_ROWS, true)) {
                continue;
            }
            $values = [];
            $size = 0;
            foreach ($this->rows($table) as $row) {
                $values[] = $line = '('.implode(',', array_map($this->quote(...), $row)).')';
                $size += strlen($line);
                // Stay below max_allowed_packet of small hosts
                if ($size > 500_000) {
                    $write("INSERT INTO `{$table}` VALUES ".implode(',', $values).';');
                    $values = [];
                    $size = 0;
                }
            }
            if ($values) {
                $write("INSERT INTO `{$table}` VALUES ".implode(',', $values).';');
            }
        }
        $write(self::END);
        if (! gzclose($out) || ! rename($file.'.part', $file)) {
            throw new RuntimeException("{$file} could not be written.");
        }
    }

    /**
     * Puts everything back and drops tables that came later.
     *
     * @param  list<string>  $tables  of both versions
     */
    public function restore(string $file, array $tables): void
    {
        $last = '';
        foreach ($this->lines($file) as $line) {
            $last = $line;
        }
        if ($last !== self::END) {
            throw new RuntimeException("The backup {$file} is incomplete.");
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
        foreach ($this->existing($tables) as $table) {
            $this->pdo->exec("DROP TABLE `{$table}`");
        }
        foreach ($this->lines($file) as $line) {
            if ($line !== self::END) {
                $this->pdo->exec($line);
            }
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @return iterable<string> */
    private function lines(string $file): iterable
    {
        $in = gzopen($file, 'rb') ?: throw new RuntimeException("{$file} could not be read.");
        while (($line = gzgets($in)) !== false) {
            yield rtrim($line, "\n");
        }
        gzclose($in);
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function existing(array $tables): array
    {
        return array_values(array_intersect($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), $tables));
    }

    /** @return iterable<list<scalar|null>> */
    private function rows(string $table): iterable
    {
        $buffered = PHP_VERSION_ID >= 80500 ? Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $this->pdo->setAttribute($buffered, false);
        $rows = $this->pdo->query("SELECT * FROM `{$table}`");
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            yield $row;
        }
        $rows->closeCursor();
        $this->pdo->setAttribute($buffered, true);
    }

    private function quote(mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_int($value), is_float($value) => (string) $value,
            // Binary data and anything else that could be changed by the character set
            ! preg_match('//u', $value) => '0x'.bin2hex($value),
            default => $this->pdo->quote($value),
        };
    }
}
