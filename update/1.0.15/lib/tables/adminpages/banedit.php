<?php

namespace Awz\Banobots\Tables\AdminPages;

use Bitrix\Main\Error;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Result;
use Awz\Admin\IForm;
use Awz\Admin\IParams;
use Awz\Banobots\Access\AccessController;
use Awz\Banobots\Tables\BanTable;

Loc::loadMessages(__FILE__);

class BanEdit extends IForm implements IParams {

    public function __construct($params){
        parent::__construct($params);
        if(!AccessController::isEditSettings()){
            $this->addError(new Error(Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_NO_RIGHTS')));
            $this->setParam('HIDE_FORM', true);
        }
    }

    public function defaultInterface(){
        if($this->getParam('HIDE_FORM')){
            $this->showForm();
            return;
        }
        parent::defaultInterface();
    }

    public function trigerCheckActionAdd($func){
        return array($this, 'addBan');
    }

    public function trigerCheckActionUpdate($func){
        return array($this, 'updateBan');
    }

    public function addBan($arData){
        $exists = BanTable::getList(array(
            'filter' => array('=IP' => $arData['IP'], '=ACTIVE' => 'Y'),
            'select' => array('ID'),
            'limit' => 1
        ))->fetch();
        if($exists){
            $result = new Result();
            $result->addError(new Error(
                Loc::getMessage(
                    'AWZ_BANOBOTS_S_BAN_EDIT_IP_EXISTS',
                    array('#IP#' => $arData['IP'], '#ID#' => $exists['ID'])
                )
            ));
            return $result;
        }
        return BanTable::add($arData);
    }

    public function updateBan($primary, $arData){
        $exists = BanTable::getList(array(
            'filter' => array('=IP' => $arData['IP'], '=ACTIVE' => 'Y', '!=ID' => $primary['ID']),
            'select' => array('ID'),
            'limit' => 1
        ))->fetch();
        if($exists){
            $result = new Result();
            $result->addError(new Error(
                Loc::getMessage(
                    'AWZ_BANOBOTS_S_BAN_EDIT_IP_EXISTS',
                    array('#IP#' => $arData['IP'], '#ID#' => $exists['ID'])
                )
            ));
            return $result;
        }
        return BanTable::update($primary, $arData);
    }

    public function checkFieldIp($arField){
        $ip = trim((string)($_REQUEST[$arField['NAME']] ?? ''));
        if($ip === ''){
            $this->addError(new Error(Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_IP_EMPTY')));
            return false;
        }
        $parts = explode('.', $ip);
        $valid = (count($parts) === 4);
        if($valid){
            foreach($parts as $part){
                if(!ctype_digit($part) || strlen($part) > 3 || (int)$part > 255){
                    $valid = false;
                    break;
                }
            }
        }
        if(!$valid){
            $this->addError(new Error(Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_IP_INVALID', array('#IP#' => $ip))));
            return false;
        }
        return $ip;
    }

    public static function getTitle(): string
    {
        return Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_TITLE');
    }

    public static function getParams(): array
    {
        $arParams = array(
            "ENTITY" => "\\Awz\\Banobots\\Tables\\BanTable",
            "LIST_URL" => '/bitrix/admin/awz_banobots_ban_list.php',
            "DEFAULT_VALUES" => array(
                'FIELD_ACTIVE' => 'Y',
            ),
            "TABS" => array(
                "edit1" => array(
                    "NAME" => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_TAB'),
                    "FIELDS" => array(
                        'IP' => array(
                            'NAME' => 'IP',
                            'TITLE' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_IP'),
                            'REQUIRED' => true,
                            'CHECK_FUNK' => 'checkFieldIp',
                            'HINT' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_IP_HINT'),
                            'SIZE' => 30,
                        ),
                        'ACTIVE' => array(
                            'NAME' => 'ACTIVE',
                            'TYPE' => 'BOOL',
                            'TITLE' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_ACTIVE'),
                        ),
                        'COUNTRY' => array(
                            'NAME' => 'COUNTRY',
                            'TITLE' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_COUNTRY'),
                            'HINT' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_COUNTRY_HINT'),
                            'SIZE' => 10,
                        ),
                        'USER_AGENT' => array(
                            'NAME' => 'USER_AGENT',
                            'TYPE' => 'TEXTAREA',
                            'COLS' => 42,
                            'ROWS' => 3,
                            'TITLE' => Loc::getMessage('AWZ_BANOBOTS_S_BAN_EDIT_FIELD_UA'),
                        ),
                    )
                )
            )
        );
        return $arParams;
    }
}
