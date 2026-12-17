<?php

namespace Awz\Banobots\Tables;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Data\Internal\DeleteByFilterTrait;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\Type\DateTime;

class BanTable extends DataManager
{
    use DeleteByFilterTrait;

    public static function getTableName()
    {
        return 'awz_banobots_ban';
    }

    public static function getMap()
    {
        return array(
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),
            (new DatetimeField('DATE_BAN'))
                ->configureDefaultValue(function(){
                    return new DateTime();
                }),
            (new StringField('IP'))
                ->configureSize(50),
            // префикс IP "a.b.c." для быстрого поиска по подсети /24 (заполняется автоматически при добавлении записи)
            (new StringField('IP_SUBNET'))
                ->configureSize(16)
                ->configureDefaultValue(''),
            (new StringField('COUNTRY'))
                ->configureSize(10),
            (new StringField('USER_AGENT'))
                ->configureSize(500),
            (new StringField('PAGE'))
                ->configureSize(500),
            (new StringField('REFERER'))
                ->configureSize(500),
            (new BooleanField('ACTIVE'))
                ->configureValues('N', 'Y')
                ->configureDefaultValue(true),
        );
    }

    // префикс IP "a.b.c." для быстрого поиска по подсети /24
    public static function getSubnetPrefix($ip)
    {
        $ipParts = explode('.', (string)$ip);
        if (count($ipParts) === 4 && ctype_digit($ipParts[0]) && ctype_digit($ipParts[1]) && ctype_digit($ipParts[2])) {
            return $ipParts[0].'.'.$ipParts[1].'.'.$ipParts[2].'.';
        }
        return '';
    }

    public static function onBeforeAdd(\Bitrix\Main\ORM\Event $event)
    {
        $fields = $event->getParameter('fields');
        $result = new \Bitrix\Main\ORM\EventResult();
        $result->modifyFields(array(
            'IP_SUBNET' => self::getSubnetPrefix(isset($fields['IP']) ? (string)$fields['IP'] : '')
        ));
        return $result;
    }

    public static function onBeforeUpdate(\Bitrix\Main\ORM\Event $event)
    {
        $fields = $event->getParameter('fields');
        $result = new \Bitrix\Main\ORM\EventResult();
        if (array_key_exists('IP', $fields)) {
            $result->modifyFields(array(
                'IP_SUBNET' => self::getSubnetPrefix((string)$fields['IP'])
            ));
        }
        return $result;
    }
}
