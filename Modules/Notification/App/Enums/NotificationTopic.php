<?php

namespace Modules\Notification\App\Enums;

enum NotificationTopic: string
{
    // Topic types
    case TRIP = 'trip';
    case COMPANY = 'company';
    case TENANT = 'tenant';
    case ROLE = 'role';
    case USER_TYPE = 'user_type';
    case SYSTEM = 'system';
    case ALL_USERS = 'all_users';
    
    /**
     * Build topic key for trip
     */
    public static function trip(int $tripId): string
    {
        return self::TRIP->value . ":{$tripId}";
    }
    
    /**
     * Build topic key for company/tenant
     */
    public static function company(int $tenantId): string
    {
        return self::COMPANY->value . ":{$tenantId}";
    }
    
    /**
     * Build topic key for role
     */
    public static function role(string $role): string
    {
        return self::ROLE->value . ":{$role}";
    }
    
    /**
     * Build topic key for user type
     */
    public static function userType(int $userType): string
    {
        return self::USER_TYPE->value . ":{$userType}";
    }
    
    /**
     * Parse topic to get type and identifier
     */
    public static function parse(string $topic): array
    {
        $parts = explode(':', $topic, 2);
        return [
            'type' => $parts[0] ?? null,
            'identifier' => $parts[1] ?? null,
        ];
    }
}

