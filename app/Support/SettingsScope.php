<?php

namespace App\Support;

/**
 * Route and redirect metadata for the settings area of each role.
 */
class SettingsScope
{
    public const ACCOUNT = 'account';

    public const SELLER = 'seller';

    public const ADMIN = 'admin';

    public static function normalize(?string $scope): string
    {
        return in_array($scope, [self::SELLER, self::ADMIN], true) ? $scope : self::ACCOUNT;
    }

    public static function baseUrl(?string $scope): string
    {
        return match (self::normalize($scope)) {
            self::SELLER => '/seller/settings',
            self::ADMIN => '/admin/settings',
            default => '/settings',
        };
    }

    public static function profileRoute(?string $scope): string
    {
        return match (self::normalize($scope)) {
            self::SELLER => 'seller.settings.profile.edit',
            self::ADMIN => 'admin.settings.profile.edit',
            default => 'profile.edit',
        };
    }
}
