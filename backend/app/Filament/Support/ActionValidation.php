<?php

namespace App\Filament\Support;

use Illuminate\Validation\ValidationException;

class ActionValidation
{
    public static function run($livewire, callable $operation): mixed
    {
        try { return $operation(); }
        catch (ValidationException $exception) {
            $path = 'mountedActions.' . array_key_last($livewire->mountedActions) . '.data.';
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[str_starts_with($field, $path) ? $field : $path . $field] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
    }
}
