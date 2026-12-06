<?php
/**
 * @var CUpdater $updater
 */
$moduleId = 'awz.banobots';
global $DB;
// Проверяем, существует ли папка с js в самом обновлении
if(\Bitrix\Main\ModuleManager::isModuleInstalled($moduleId)){
    if (is_dir(__DIR__ . '/install/js'))
    {
        $updater->CopyFiles("install/js", "bitrix/js/".$moduleId);
    }
    if (is_dir(__DIR__ . '/install/css'))
    {
        $updater->CopyFiles("install/css", "bitrix/css/".$moduleId);
    }
    if (is_dir(__DIR__ . '/install/admin'))
    {
        $updater->CopyFiles("install/admin", "bitrix/admin");
    }

    if ($DB->TableExists('awz_banobots_ban')) {
        $arFields = $DB->GetTableFields('awz_banobots_ban');
        $isMysql = ($DB->type !== 'pgsql');

        // миграция 1.0.2: колонки PAGE и REFERER
        if ($arFields && !array_key_exists('PAGE', $arFields)) {
            if ($isMysql) {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD PAGE VARCHAR(500) NOT NULL DEFAULT ''");
            } else {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD PAGE VARCHAR(500) DEFAULT ''");
            }
        }
        if ($arFields && !array_key_exists('REFERER', $arFields)) {
            if ($isMysql) {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD REFERER VARCHAR(500) NOT NULL DEFAULT ''");
            } else {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD REFERER VARCHAR(500) DEFAULT ''");
            }
        }

        // миграция 1.0.14: колонка IP_SUBNET
        if ($arFields && !array_key_exists('IP_SUBNET', $arFields)) {
            if ($isMysql) {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT '' AFTER IP");
            } else {
                $DB->Query("ALTER TABLE awz_banobots_ban ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT ''");
            }
        }

        // миграция 1.0.14: бэкфилл подсетей для существующих записей
        if ($isMysql) {
            $DB->Query("UPDATE awz_banobots_ban SET IP_SUBNET = CONCAT(SUBSTRING_INDEX(IP, '.', 3), '.')".
                " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''");
        } else {
            $DB->Query("UPDATE awz_banobots_ban SET IP_SUBNET = split_part(IP, '.', 1)||'.'||split_part(IP, '.', 2)||'.'||split_part(IP, '.', 3)||'.'".
                " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''");
        }

        // миграция 1.0.14: индексы
        $indexes = array(
            'AWZ_BANOBOTS_BAN_ACTIVE_IP' => '(`ACTIVE`, `IP`)',
            'AWZ_BANOBOTS_BAN_ACTIVE_SUBNET' => '(`ACTIVE`, `IP_SUBNET`)',
            'AWZ_BANOBOTS_BAN_DATE' => '(`DATE_BAN`)',
        );
        foreach ($indexes as $indexName => $columnsSql) {
            if ($isMysql) {
                $dbRes = $DB->Query("SHOW INDEX FROM awz_banobots_ban WHERE Key_name = '".$indexName."'");
                if (!$dbRes->Fetch()) {
                    $DB->Query("ALTER TABLE awz_banobots_ban ADD INDEX ".$indexName." ".$columnsSql);
                }
            } else {
                $DB->Query("CREATE INDEX IF NOT EXISTS ".$indexName." ON awz_banobots_ban ".
                    str_replace('`', '"', $columnsSql));
            }
        }
    }

    // регистрация агента очистки таблицы банов для версий 1.0.2
    $agentName = '\Awz\Banobots\Handlers::cleanBanTableAgent();';
    $dbAgent = \CAgent::GetList(
        array('ID' => 'DESC'),
        array('MODULE_ID' => $moduleId, 'NAME' => $agentName)
    );
    if (!$dbAgent->Fetch()) {
        \CAgent::AddAgent(
            $agentName,
            $moduleId,
            'N',
            86400,
            '',
            'Y',
            ConvertTimeStamp(time()+60, 'FULL')
        );
    }
}
