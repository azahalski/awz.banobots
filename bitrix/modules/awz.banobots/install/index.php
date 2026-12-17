<?php
use Bitrix\Main\Localization\Loc,
    Bitrix\Main\EventManager,
    Bitrix\Main\ModuleManager,
	Bitrix\Main\Config\Option,
    Bitrix\Main\Application;

Loc::loadMessages(__FILE__);

class awz_banobots extends CModule
{
	var $MODULE_ID = "awz.banobots";
	var $MODULE_VERSION;
	var $MODULE_VERSION_DATE;
	var $MODULE_NAME;
	var $MODULE_DESCRIPTION;

    public function __construct()
	{
        $arModuleVersion = array();
        include(__DIR__.'/version.php');

        $this->MODULE_VERSION = $arModuleVersion["VERSION"];
        $this->MODULE_VERSION_DATE = $arModuleVersion["VERSION_DATE"];

        $this->MODULE_NAME = Loc::getMessage("AWZ_BANOBOTS_MODULE_NAME");
        $this->MODULE_DESCRIPTION = Loc::getMessage("AWZ_BANOBOTS_MODULE_DESCRIPTION");
		$this->PARTNER_NAME = Loc::getMessage("AWZ_PARTNER_NAME");
		$this->PARTNER_URI = "https://zahalski.dev/";

		return true;
	}

    function DoInstall()
    {
        global $APPLICATION, $step;

        $this->InstallFiles();
        $this->InstallDB();
        $this->checkOldInstallTables();
        $this->InstallEvents();
        $this->createAgents();

        ModuleManager::RegisterModule($this->MODULE_ID);

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage("AWZ_BANOBOTS_MODULE_NAME"),
            $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/'. $this->MODULE_ID .'/install/solution.php'
        );

        return true;
    }

    function DoUninstall()
    {
        global $APPLICATION, $step;

        $step = intval($step);
        if($step < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('AWZ_BANOBOTS_INSTALL_TITLE'),
                $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/'. $this->MODULE_ID .'/install/unstep.php'
            );
        }
        elseif($step == 2) {
            if($_REQUEST['save'] != 'Y' && !isset($_REQUEST['save'])) {
                $this->UnInstallDB();
            }
            $this->UnInstallFiles();
            $this->UnInstallEvents();
            $this->deleteAgents();

            if($_REQUEST['saveopts'] != 'Y' && !isset($_REQUEST['saveopts'])) {
                \Bitrix\Main\Config\Option::delete($this->MODULE_ID);
            }

            ModuleManager::UnRegisterModule($this->MODULE_ID);
            return true;
        }
		
    }

    function InstallDB()
    {
        global $DB, $DBType, $APPLICATION;
        $connection = \Bitrix\Main\Application::getConnection();
        $this->errors = false;
        if(!$this->errors && !$DB->TableExists(implode('_', explode('.',$this->MODULE_ID)).'_permission')) {
            $this->errors = $DB->RunSQLBatch($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/" . $this->MODULE_ID . "/install/db/".$connection->getType()."/access.sql");
        }
        if(!$this->errors && !$DB->TableExists(implode('_', explode('.',$this->MODULE_ID)).'_ban')) {
            $this->errors = $DB->RunSQLBatch($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/" . $this->MODULE_ID . "/install/db/".$connection->getType()."/ban.sql");
        }
        if(!$this->errors) {
            $this->upgradeBanTable($connection);
        }
        if (!$this->errors) {
            return true;
        } else {
            $APPLICATION->ThrowException(implode("", $this->errors));
            return $this->errors;
        }
    }

    /**
     * Миграция существующей таблицы банов: колонка IP_SUBNET + индексы под горячие запросы
     */
    function upgradeBanTable($connection)
    {
        $tableName = 'awz_banobots_ban';
        if (!$connection->isTableExists($tableName)) {
            return true;
        }
        $sqlHelper = $connection->getSqlHelper();
        try {
            $columns = $connection->getTableFields($tableName);
        } catch (\Exception $e) {
            $columns = array();
        }
        $isMysql = ($connection->getType() === 'mysql');
        try {
            if (!isset($columns['IP_SUBNET'])) {
                if ($isMysql) {
                    $connection->queryExecute("ALTER TABLE ".$sqlHelper->quote($tableName)." ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT '' AFTER IP");
                } else {
                    $connection->queryExecute("ALTER TABLE ".$sqlHelper->quote($tableName)." ADD COLUMN IP_SUBNET VARCHAR(16) NOT NULL DEFAULT ''");
                }
                // разовая привязка существующих записей к подсетям /24
                if ($isMysql) {
                    $connection->queryExecute(
                        "UPDATE ".$sqlHelper->quote($tableName).
                        " SET IP_SUBNET = CONCAT(SUBSTRING_INDEX(IP, '.', 3), '.')".
                        " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''"
                    );
                } else {
                    $connection->queryExecute(
                        "UPDATE ".$sqlHelper->quote($tableName).
                        " SET IP_SUBNET = split_part(IP, '.', 1)||'.'||split_part(IP, '.', 2)||'.'||split_part(IP, '.', 3)||'.'".
                        " WHERE IP LIKE '%.%.%.%' AND IP_SUBNET = ''"
                    );
                }
            }
            $this->createIndexIfNotExists($connection, $tableName, 'AWZ_BANOBOTS_BAN_ACTIVE_IP', "({$sqlHelper->quote('ACTIVE')}, {$sqlHelper->quote('IP')})", $isMysql);
            $this->createIndexIfNotExists($connection, $tableName, 'AWZ_BANOBOTS_BAN_ACTIVE_SUBNET', "({$sqlHelper->quote('ACTIVE')}, {$sqlHelper->quote('IP_SUBNET')})", $isMysql);
            $this->createIndexIfNotExists($connection, $tableName, 'AWZ_BANOBOTS_BAN_DATE', "({$sqlHelper->quote('DATE_BAN')})", $isMysql);
        } catch (\Exception $e) {
        }
        return true;
    }

    function createIndexIfNotExists($connection, $tableName, $indexName, $columnsSql, $isMysql)
    {
        if ($isMysql) {
            $res = $connection->query("SHOW INDEX FROM ".$connection->getSqlHelper()->quote($tableName)." WHERE Key_name = '".$indexName."'");
            if ($res->fetch()) {
                return true;
            }
            $connection->queryExecute("ALTER TABLE ".$connection->getSqlHelper()->quote($tableName)." ADD INDEX ".$indexName." ".$columnsSql);
        } else {
            $connection->queryExecute("CREATE INDEX IF NOT EXISTS ".$indexName." ON ".$connection->getSqlHelper()->quote($tableName)." ".$columnsSql);
        }
        return true;
    }

    function UnInstallDB()
    {
        global $DB, $DBType, $APPLICATION;
        $connection = \Bitrix\Main\Application::getConnection();
        $this->errors = false;
        if (!$this->errors) {
            $this->errors = $DB->RunSQLBatch($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/" . $this->MODULE_ID . "/install/db/" . $connection->getType() . "/unaccess.sql");
        }
        if (!$this->errors) {
            if ($connection->isTableExists('awz_banobots_ban')) {
                $connection->dropTable('awz_banobots_ban');
            }
        }
        if (!$this->errors) {
            return true;
        }
        else {
            $APPLICATION->ThrowException(implode("", $this->errors));
            return $this->errors;
        }
    }

    function InstallEvents()
    {
        $eventManager = EventManager::getInstance();
        $eventManager->registerEventHandlerCompatible(
            'main', 'OnBeforeProlog',
            $this->MODULE_ID, '\\Awz\\Banobots\\Handlers', 'autoBanByCountryAllowList'
        );
        $eventManager->registerEventHandlerCompatible(
            'main', 'OnAfterUserUpdate',
            $this->MODULE_ID, '\\Awz\\Banobots\\Access\\Handlers', 'OnAfterUserUpdate'
        );
        $eventManager->registerEventHandlerCompatible(
            'main', 'OnAfterUserAdd',
            $this->MODULE_ID, '\\Awz\\Banobots\\Access\\Handlers', 'OnAfterUserUpdate'
        );
        return true;
    }

    function UnInstallEvents()
    {
        $eventManager = EventManager::getInstance();
        $eventManager->unRegisterEventHandler(
            'main', 'OnBeforeProlog',
            $this->MODULE_ID, '\\Awz\\Banobots\\Handlers', 'autoBanByCountryAllowList'
        );
        $eventManager->unRegisterEventHandler(
            'main', 'OnAfterUserUpdate',
            $this->MODULE_ID, '\\Awz\\Banobots\\Access\\Handlers', 'OnAfterUserUpdate'
        );
        $eventManager->unRegisterEventHandler(
            'main', 'OnAfterUserAdd',
            $this->MODULE_ID, '\\Awz\\Banobots\\Access\\Handlers', 'OnAfterUserUpdate'
        );
        return true;
    }

    function InstallFiles()
    {
        CopyDirFiles(
            $_SERVER['DOCUMENT_ROOT']."/bitrix/modules/".$this->MODULE_ID."/install/components/banobots.config.permissions/",
            $_SERVER['DOCUMENT_ROOT']."/bitrix/components/awz/banobots.config.permissions",
            true, true
        );
        CopyDirFiles(
            $_SERVER['DOCUMENT_ROOT']."/bitrix/modules/".$this->MODULE_ID."/install/admin/",
            $_SERVER['DOCUMENT_ROOT']."/bitrix/admin",
            true, true
        );
        return true;
    }

    function UnInstallFiles()
    {
        DeleteDirFilesEx("/bitrix/components/awz/banobots.config.permissions");
        DeleteDirFilesEx("/bitrix/admin/awz_banobots_ban_list.php");
        DeleteDirFilesEx("/bitrix/admin/awz_banobots_ban_edit.php");
        return true;
    }

    function createAgents() {
        $agentName = '\Awz\Banobots\Handlers::cleanBanTableAgent();';
        $agent = new \CAgent();
        $agentData = \CAgent::GetList(
            array('ID' => 'DESC'),
            array('MODULE_ID' => $this->MODULE_ID, 'NAME' => $agentName)
        );
        if(!$agentData->Fetch()) {
            $agent->AddAgent(
                $agentName,
                $this->MODULE_ID,
                'N',
                86400,
                '',
                'Y',
                ConvertTimeStamp(time()+60, 'FULL')
            );
        }
        return true;
    }

    function deleteAgents() {
        CAgent::RemoveModuleAgents($this->MODULE_ID);
        return true;
    }

    function checkOldInstallTables()
    {
        return true;
    }

}