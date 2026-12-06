миграция 1.0.14
```php 
use Bitrix\Main\Application;

function awzBanobotsImporterOut($msg)
{
    if (php_sapi_name() === 'cli') {
        echo $msg.PHP_EOL;
    } else {
        echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8').'<br>'.PHP_EOL;
    }
}

$connection = Application::getConnection();
$sqlHelper = $connection->getSqlHelper();
$tableName = 'awz_banobots_ban';
$isMysql = ($connection->getType() === 'mysql');
$qTable = $sqlHelper->quote($tableName);

awzBanobotsImporterOut('DB type: '.$connection->getType());

if (!$connection->isTableExists($tableName)) {
    awzBanobotsImporterOut("Table {$tableName} does not exist. Install module first.");
    exit(1);
}

try {
    $columns = $connection->getTableFields($tableName);
} catch (\Exception $e) {
    $columns = array();
}

// 1. Колонка IP_SUBNET
if (!isset($columns['IP_SUBNET'])) {
    if ($isMysql) {
        $connection->queryExecute("ALTER TABLE {$qTable} ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT '' AFTER IP");
    } else {
        $connection->queryExecute("ALTER TABLE {$qTable} ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT ''");
    }
    awzBanobotsImporterOut('Column IP_SUBNET added');
} else {
    awzBanobotsImporterOut('Column IP_SUBNET already exists, skip');
}

// 2. Бэкфилл подсетей для существующих записей
if ($isMysql) {
    $sql = "UPDATE {$qTable} SET IP_SUBNET = CONCAT(SUBSTRING_INDEX(IP, '.', 3), '.')".
        " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''";
} else {
    $sql = "UPDATE {$qTable} SET IP_SUBNET = split_part(IP, '.', 1)||'.'||split_part(IP, '.', 2)||'.'||split_part(IP, '.', 3)||'.'".
        " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''";
}
$connection->queryExecute($sql);
awzBanobotsImporterOut('IP_SUBNET backfilled');

// 3. Индексы
function awzBanobotsCreateIndex($connection, $qTable, $indexName, $columnsSql, $isMysql)
{
    if ($isMysql) {
        $res = $connection->query("SHOW INDEX FROM {$qTable} WHERE Key_name = '".$indexName."'");
        if ($res->fetch()) {
            awzBanobotsImporterOut("Index {$indexName} already exists, skip");
            return;
        }
        $connection->queryExecute("ALTER TABLE {$qTable} ADD INDEX {$indexName} {$columnsSql}");
    } else {
        $connection->queryExecute("CREATE INDEX IF NOT EXISTS {$indexName} ON {$qTable} {$columnsSql}");
    }
    awzBanobotsImporterOut("Index {$indexName} created");
}

awzBanobotsCreateIndex($connection, $qTable, 'AWZ_BANOBOTS_BAN_ACTIVE_IP',
    "({$sqlHelper->quote('ACTIVE')}, {$sqlHelper->quote('IP')})", $isMysql);
awzBanobotsCreateIndex($connection, $qTable, 'AWZ_BANOBOTS_BAN_ACTIVE_SUBNET',
    "({$sqlHelper->quote('ACTIVE')}, {$sqlHelper->quote('IP_SUBNET')})", $isMysql);
awzBanobotsCreateIndex($connection, $qTable, 'AWZ_BANOBOTS_BAN_DATE',
    "({$sqlHelper->quote('DATE_BAN')})", $isMysql);

awzBanobotsImporterOut('Migration done');
```