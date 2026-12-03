<?php

namespace App\Support;

use App\Models\StudyGroup;

class JoinCode
{
    /** Código de 6 letras/números, sin O/0/I/1 para que no se confundan al dictarlo. */
    public static function generate(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (StudyGroup::where('code', $code)->exists());

        return $code;
    }
}
