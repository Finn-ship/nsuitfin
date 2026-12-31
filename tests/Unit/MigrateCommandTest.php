<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

/**
 * Tests migration file selection and apply logic against a temp SQLite file
 * without bootstrapping the full Runway CLI.
 */
class MigrateCommandTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $migrationsDir;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/flight_skeleton_migrate_' . uniqid('', true) . '.sqlite';
        $this->migrationsDir = sys_get_temp_dir() . '/flight_skeleton_migrations_' . uniqid('', true);
        mkdir($this->migrationsDir, 0775, true);

        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INTEGER PRIMARY KEY, name TEXT);\n"
            . "INSERT INTO demo (name) VALUES ('alpha');\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.mysql.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INT PRIMARY KEY, name VARCHAR(255));\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240102000000_other.sql',
            "CREATE TABLE IF NOT EXISTS other (id INTEGER PRIMARY KEY);\n"
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
        $files = glob($this->migrationsDir . '/*');
        if ($files) {
            foreach ($files as $f) {
                unlink($f);
            }
        }
        if (is_dir($this->migrationsDir)) {
            rmdir($this->migrationsDir);
        }
    }

    public function testListMigrationFilesFiltersByDriver(): void
    {
        $sqlite = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $sqliteNames = array_map('basename', $sqlite);
        $this->assertSame(
            ['20240101000000_test_table.sql', '20240102000000_other.sql'],
            $sqliteNames
        );

        $mysql = MigrateCommand::listMigrationFiles($this->migrationsDir, 'mysql');
        $mysqlNames = array_map('basename', $mysql);
        $this->assertSame(['20240101000000_test_table.mysql.sql'], $mysqlNames);

        $this->assertTrue(MigrateCommand::isMysqlMigrationName('foo.mysql.sql'));
        $this->assertFalse(MigrateCommand::isMysqlMigrationName('foo.sql'));
    }

    public function testApplyMigrationsToSqlite(): void
    {
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);

        $db = DatabaseFactory::create($config);
        $this->assertInstanceOf(SimplePdo::class, $db);

        $db->exec(
            'CREATE TABLE IF NOT EXISTS _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
        );

        $files = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $name = basename($file);
            $sql = file_get_contents($file);
            if ($sql === false) {
                $this->fail('Unable to read migration file: ' . $name);
            }
            $db->beginTransaction();
            try {
                foreach ($this->splitSql($sql) as $statement) {
                    $db->exec($statement);
                }
                $stmt = $db->prepare('INSERT INTO _migrations (name, applied_at) VALUES (?, ?)');
                $stmt->execute([$name, date('c')]);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }

        $count = $db->fetchField('SELECT COUNT(*) FROM demo');
        $this->assertSame(1, (int) $count);

        $applied = $db->fetchField('SELECT COUNT(*) FROM _migrations');
        $this->assertSame(2, (int) $applied);

        // Second run should not re-apply (simulate tracking check)
        $names = $db->fetchAll('SELECT name FROM _migrations');
        $this->assertCount(2, $names);
    }

    public function testFinancialDataRequirementsMigrationSeedsTheMvpStatements(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261230120000_create_financial_data_requirements.sql';
        $sql = file_get_contents($migrationPath);
        if ($sql === false) {
            $this->fail('Unable to read financial data requirements migration.');
        }

        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }

        $this->assertSame(27, (int) $db->fetchField('SELECT COUNT(*) FROM financial_data_requirements'));
        $this->assertSame(14, (int) $db->fetchField("SELECT COUNT(*) FROM financial_data_requirements WHERE type_etat = 'bilan'"));
        $this->assertSame(9, (int) $db->fetchField("SELECT COUNT(*) FROM financial_data_requirements WHERE type_etat = 'resultat'"));
        $this->assertSame(4, (int) $db->fetchField("SELECT COUNT(*) FROM financial_data_requirements WHERE type_etat = 'flux_tresorerie'"));

        $firstItem = $db->fetchRow('SELECT id, code, libelle, libelle_moteur, type_etat FROM financial_data_requirements WHERE code = ?', ['B1']);
        $this->assertNotNull($firstItem);
        $this->assertSame([
            'id' => 1,
            'code' => 'B1',
            'libelle' => 'Total de l’actif',
            'libelle_moteur' => 'Total Assets',
            'type_etat' => 'bilan',
        ], $firstItem->getData());
    }

    public function testAnalysisOptionsMigrationSeedsRequirementsAndMappingsIdempotently(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $root = dirname(__DIR__, 2) . '/migrations/';
        foreach ([
            '20261230120000_create_financial_data_requirements.sql',
            '20261230180000_add_analysis_options.sql',
        ] as $filename) {
            $sql = file_get_contents($root . $filename);
            if ($sql === false) {
                $this->fail('Unable to read migration: ' . $filename);
            }
            foreach ($this->splitSql($sql) as $statement) {
                $db->exec($statement);
            }
        }

        $this->assertSame(38, (int) $db->fetchField('SELECT COUNT(*) FROM financial_data_requirements'));
        $this->assertSame(4, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_option'));
        $this->assertSame(47, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data'));
        $this->assertSame(12, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data WHERE analyse_option_id = 1'));
        $this->assertSame(13, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data WHERE analyse_option_id = 2'));
        $this->assertSame(13, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data WHERE analyse_option_id = 3'));
        $this->assertSame(9, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data WHERE analyse_option_id = 4'));

        $sql = file_get_contents($root . '20261230180000_add_analysis_options.sql');
        if ($sql === false) {
            $this->fail('Unable to reread analysis options migration.');
        }
        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }
        $this->assertSame(38, (int) $db->fetchField('SELECT COUNT(*) FROM financial_data_requirements'));
        $this->assertSame(4, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_option'));
        $this->assertSame(47, (int) $db->fetchField('SELECT COUNT(*) FROM analyse_financial_data'));
    }

    public function testSuperuserMigrationAddsZeroOneFlagAndInitialAccountProvisioningIsIdempotent(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $root = dirname(__DIR__, 2) . '/migrations/';
        foreach (['20261229120000_create_accounts.sql', '20261231090000_add_users_superuser.sql'] as $filename) {
            $sql = file_get_contents($root . $filename);
            if ($sql === false) {
                $this->fail('Unable to read migration: ' . $filename);
            }
            foreach ($this->splitSql($sql) as $statement) {
                $db->exec($statement);
            }
        }
        $db->exec('CREATE TABLE user_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL UNIQUE, jeton_disponible INTEGER NOT NULL DEFAULT 0)');

        $command = new MigrateCommand([]);
        $seed = new \ReflectionMethod(MigrateCommand::class, 'ensureInitialSuperuser');
        $seed->setAccessible(true);
        $seed->invoke($command, $db);
        $seed->invoke($command, $db);

        $admin = $db->fetchRow('SELECT id, email, password_hash, superuser FROM users WHERE email = ?', ['admin@admin.com']);
        $this->assertNotNull($admin);
        $adminData = $admin->getData();
        $this->assertSame(1, (int) $adminData['superuser']);
        $this->assertTrue(password_verify('&&&&&&&&&&&&', (string) $adminData['password_hash']));
        $this->assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM users'));
        $this->assertSame(0, (int) $db->fetchField('SELECT jeton_disponible FROM user_jeton WHERE user_id = ?', [(int) $adminData['id']]));

        $db->runQuery('INSERT INTO organizations (name) VALUES (?)', ['Regular organization']);
        $db->runQuery(
            'INSERT INTO users (organization_id, full_name, email, password_hash) VALUES (?, ?, ?, ?)',
            [(int) $db->lastInsertId(), 'Regular user', 'user@example.com', password_hash('example-pass', PASSWORD_DEFAULT)]
        );
        $this->assertSame(0, (int) $db->fetchField('SELECT superuser FROM users WHERE email = ?', ['user@example.com']));
    }

    public function testTokenSubscriptionMigrationCreatesTablesAndBackfillsUserBalances(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $root = dirname(__DIR__, 2) . '/migrations/';
        $accountsSql = file_get_contents($root . '20261229120000_create_accounts.sql');
        if ($accountsSql === false) {
            $this->fail('Unable to read the accounts migration.');
        }
        foreach ($this->splitSql($accountsSql) as $statement) {
            $db->exec($statement);
        }
        $db->runQuery('INSERT INTO organizations (name) VALUES (?)', ['Existing organization']);
        $organizationId = (int) $db->lastInsertId();
        $db->runQuery(
            'INSERT INTO users (organization_id, full_name, email, password_hash) VALUES (?, ?, ?, ?)',
            [$organizationId, 'Existing user', 'existing@example.com', password_hash('example-pass', PASSWORD_DEFAULT)]
        );

        $subscriptionSql = file_get_contents($root . '20261231100000_create_token_subscription_tables.sql');
        if ($subscriptionSql === false) {
            $this->fail('Unable to read the token subscription migration.');
        }
        foreach ($this->splitSql($subscriptionSql) as $statement) {
            $db->exec($statement);
        }

        $this->assertSame(5, (int) $db->fetchField(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN (?, ?, ?, ?, ?)",
            ['code_jeton', 'jeton_conso_exercice', 'user_code', 'user_jeton_conso', 'user_jeton']
        ));
        $this->assertSame(0, (int) $db->fetchField('SELECT jeton_disponible FROM user_jeton WHERE user_id = ?', [1]));
    }


    public function testSplitSqlPreservesUtf8Characters(): void
    {
        $sql = "-- comment with 日本語\n"
            . "INSERT INTO demo (name) VALUES ('Καλημέρα');\n"
            . "INSERT INTO demo (name) VALUES ('emoji 🚀');\n";

        $cmd = new MigrateCommand([]);
        $method = new \ReflectionMethod(MigrateCommand::class, 'splitSql');
        $method->setAccessible(true);
        /** @var array<int,string> $statements */
        $statements = $method->invoke($cmd, $sql);

        $this->assertCount(2, $statements);
        foreach ($statements as $statement) {
            $this->assertTrue(
                mb_check_encoding($statement, 'UTF-8'),
                'splitSql must keep statements as valid UTF-8'
            );
        }
        $this->assertStringContainsString('Καλημέρα', $statements[0]);
        $this->assertStringContainsString('🚀', $statements[1]);
    }

    /**
     * @return array<int,string>
     */
    private function splitSql(string $sql): array
    {
        $lines = preg_split('/\R/u', $sql);
        $cleaned = [];
        if ($lines !== false) {
            foreach ($lines as $line) {
                if (strpos(ltrim($line), '--') === 0) {
                    continue;
                }
                $cleaned[] = $line;
            }
        }
        $body = implode("\n", $cleaned);
        $parts = preg_split('/;\s*[\r\n]+/u', $body);
        $out = [];
        if ($parts !== false) {
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $out[] = $part;
                }
            }
        }
        return $out;
    }
}
