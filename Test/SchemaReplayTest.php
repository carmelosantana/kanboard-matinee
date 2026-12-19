<?php

require_once 'tests/units/Base.php';

use KanboardTests\units\Base;
use const Kanboard\Plugin\Matinee\Schema\VERSION;

final class SchemaReplayTest extends Base
{
    public function testRerunningEveryVersionOnAMigratedSchemaIsANoOp(): void
    {
        require_once __DIR__.'/../Schema/'.ucfirst(DB_DRIVER).'.php';
        $db = $this->container['db'];
        $pdo = $db->getConnection();
        $migrate = static function () use ($pdo): void {
            for ($version = 1; $version <= VERSION; $version++) {
                ('Kanboard\Plugin\Matinee\Schema\version_'.$version)($pdo);
            }
        };
        $migrate();
        $pdo->exec("UPDATE matinee_locks SET n = 4 WHERE name = 'streams'");

        // A second first request can start at version zero before the first one commits.
        $migrate();

        $this->assertSame(4, (int) $db->table('matinee_locks')->findOneColumn('n'));
    }
}
