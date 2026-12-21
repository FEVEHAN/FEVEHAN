<?php

namespace App\Filament\Resources\ProductQuestions\Pages;

use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProductQuestion extends ViewRecord
{
    protected static string $resource = ProductQuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProductQuestionResource::answerAction(),
            ProductQuestionResource::rejectAction(),
            DeleteAction::make(),
        ];
    }
}
