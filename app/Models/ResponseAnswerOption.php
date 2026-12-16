<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResponseAnswerOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['response_answer_id', 'option_id', 'option_text'];
}
