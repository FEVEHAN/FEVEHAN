<?php

namespace App\Domain\Content\Pages;

use App\Domain\Status\Incident;
use App\Domain\Status\Maintenance;
use App\Domain\Status\StatusBoard;
use Illuminate\Http\Request;

/**
 * System status (design-system/src/pages_services.py › system_status): the
 * board, the notice, incidents and maintenance from App\Domain\Status\StatusBoard.
 */
class StatusPage implements ContentPage
{
    public function __construct(private StatusBoard $board) {}

    /**
     * @return array{services: list<array<string, mixed>>, notice: array{kind: string, title: string, text: string}|null, openIncidents: list<Incident>, pastIncidents: list<Incident>, maintenance: list<Maintenance>}
     */
    public function data(Request $request): array
    {
        return [
            'services' => $this->board->services(),
            'notice' => $this->board->notice(),
            'openIncidents' => $this->board->openIncidents(),
            'pastIncidents' => $this->board->pastIncidents(),
            'maintenance' => $this->board->maintenance(),
        ];
    }
}
