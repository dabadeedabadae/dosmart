<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Фото к письму; data — содержимое файла в base64. */
class LetterPhoto extends Model
{
    protected $fillable = ['mime', 'data'];

    protected $hidden = ['data'];

    public function dataUri(): string
    {
        return 'data:'.$this->mime.';base64,'.$this->data;
    }
}
