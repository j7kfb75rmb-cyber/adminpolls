<?php

namespace App\Services;

use App\Exceptions\CodeGenerationException;
use App\Models\ShortLink;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;

class ShortLinkService
{
    /**
     * @param array{poll_id:int,name:string,max_completions?:?int,expires_at?:mixed,password?:?string} $data
     */
    public function create(array $data): ShortLink
    {
        $link = new ShortLink($data);
        $link->is_active = true;

        if (! empty($data['password'])) {
            $link->password_hash = Hash::make($data['password']);
        }

        for ($i = 0; $i < config('polls.link_code_max_attempts'); $i++) {
            $link->code = $this->randomCode();

            try {
                $link->save();

                return $link;
            } catch (UniqueConstraintViolationException) {
                // коллизия (в т.ч. с удалённой ссылкой) → новый код
            }
        }

        throw new CodeGenerationException('Не удалось сгенерировать уникальный код ссылки, попробуйте ещё раз.');
    }

    public function randomCode(): string
    {
        $alphabet = config('polls.link_code_alphabet');
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < config('polls.link_code_length'); $i++) {
            $code .= $alphabet[random_int(0, $max)];   // криптостойкий генератор
        }

        return $code;
    }
}