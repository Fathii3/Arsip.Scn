<?php

namespace App\Enums;

final class ArsipEnums
{
    public const DEVICE_WAITING = 'WAITING_APPROVAL';
    public const DEVICE_CONNECTED = 'CONNECTED';
    public const DEVICE_REJECTED = 'REJECTED';
    public const DEVICE_DISCONNECTED = 'DISCONNECTED';
    public const DEVICE_BLOCKED = 'BLOCKED';
    public const DEVICE_DELETED = 'DELETED';

    public const QR_ACTIVE = 'ACTIVE';
    public const QR_CLAIMED = 'CLAIMED';
    public const QR_USED = 'USED';
    public const QR_EXPIRED = 'EXPIRED';
    public const QR_REVOKED = 'REVOKED';

    public const ARSIP_PENDING = 'PENDING';
    public const ARSIP_APPROVED = 'APPROVED';
    public const ARSIP_DELETED = 'DELETED';

    public const FIELD_TYPES = ['TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE', 'STATUS'];

    public const DEVICE_CONTROL_MAP = [
        self::DEVICE_REJECTED => 'REJECT',
        self::DEVICE_DISCONNECTED => 'DISCONNECT',
        self::DEVICE_BLOCKED => 'BLOCK',
        self::DEVICE_DELETED => 'DELETE',
        self::DEVICE_CONNECTED => 'UNBLOCK',
    ];
}
