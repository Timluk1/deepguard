<?php

declare(strict_types=1);

namespace App\Enum;

enum ScanStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'В очереди',
            self::Running => 'Сканируется',
            self::Done => 'Готово',
            self::Failed => 'Ошибка',
        };
    }
}
