<?php

namespace Wttks\StrJa;

/**
 * 不正な UTF-8 と、変換できない文字の置き換えをまとめた内部処理。
 *
 * mb_scrub / mb_convert_encoding の置き換え文字は mb_substitute_character()
 * （php.ini の mbstring.substitute_character）の設定で変わる。'none' だと不正なバイトが消え、
 * 前後の文字がくっついて別の文字になる（ｶ + 不正バイト + ﾞ → ガ）。
 * 設定に左右されないよう、置き換え文字は常に ? に固定し、呼び出し元の設定は元に戻す
 * （2026-12-23 修正）。
 *
 * @internal
 */
final class Utf8
{
    /** 置き換え文字（?） */
    private const SUBSTITUTE = 0x3F;

    /**
     * 不正な UTF-8 のバイトを ? に置き換える。正しい UTF-8 はそのまま返す。
     * /u 付きの preg_* は不正な UTF-8 で失敗する（false / null を返す）ので、その前に通す。
     */
    public static function scrub(string $str): string
    {
        if (mb_check_encoding($str, 'UTF-8')) {
            return $str;
        }

        return static::withSubstitute(fn(): string => mb_scrub($str, 'UTF-8'));
    }

    /**
     * mb_convert_encoding を、変換できない文字の置き換えを ? に固定して呼ぶ。
     */
    public static function convertEncoding(string $str, string $to, string $from): string
    {
        return static::withSubstitute(fn(): string => (string) mb_convert_encoding($str, $to, $from));
    }

    /**
     * 置き換え文字を ? にして $fn を実行し、呼び出し元の設定に戻す。
     *
     * @param callable(): string $fn
     */
    private static function withSubstitute(callable $fn): string
    {
        $saved = mb_substitute_character();
        if ($saved === self::SUBSTITUTE) {
            return $fn();
        }

        mb_substitute_character(self::SUBSTITUTE);
        try {
            return $fn();
        } finally {
            mb_substitute_character($saved);
        }
    }
}
