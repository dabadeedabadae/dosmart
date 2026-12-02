<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Фото к письму; data — содержимое файла в base64. kind: letter_page — страница рукописного письма, photo — фото для близкого. */
class LetterPhoto extends Model
{
    public const KINDS = ['letter_page' => 'Страница письма', 'photo' => 'Фото'];

    protected $fillable = ['kind', 'mime', 'data'];

    protected $hidden = ['data'];

    public function dataUri(): string
    {
        return 'data:'.$this->mime.';base64,'.$this->data;
    }
}
