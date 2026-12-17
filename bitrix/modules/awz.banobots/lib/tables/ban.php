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
            // префикс IP "a.b.c." (IPv4 /24) либо "xxxx:xxxx:xxxx:xxxx:" (IPv6 /64)
            (new StringField('IP_SUBNET'))
                ->configureSize(24)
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

    // префикс IP "a.b.c." (IPv4 /24) либо "xxxx:xxxx:xxxx:xxxx:" (IPv6 /64, 20 символов)
    public static function getSubnetPrefix($ip)
    {
        $ip = trim((string)$ip);
        $ipParts = explode('.', $ip);
        if (count($ipParts) === 4 && ctype_digit($ipParts[0]) && ctype_digit($ipParts[1]) && ctype_digit($ipParts[2])) {
            return $ipParts[0].'.'.$ipParts[1].'.'.$ipParts[2].'.';
        }
        // IPv6: первые 4 hextets /64-префикса, канонично через inet_pton
        // (корректно разворачивает "::", "%",zone и IPv4-mapped формы)
        $bin = @inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16) {
            return implode(':', str_split(bin2hex(substr($bin, 0, 8)), 4)).':';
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
