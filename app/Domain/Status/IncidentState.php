<?php

namespace App\Domain\Status;

/** Where an incident on the status page stands, as its badge says it. */
enum IncidentState: string
{
    case Investigating = 'investigating';
    case Monitoring = 'monitoring';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Investigating => __('Araştırılıyor'),
            self::Monitoring => __('İzleniyor'),
            self::Resolved => __('Çözüldü'),
        };
    }

    /** The badge variant. */
    public function tone(): string
    {
        return $this === self::Resolved ? 'success' : 'warning';
    }
}
