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
     * mb_substitute_character() は 'none' / 'long' / 'entity' のモードのとき、モード名しか返さないが、
     * 内部では前に指定した文字（数値）も持っている。モード名だけ戻すとその文字が ? に変わってしまう
     * （修正後レビュー 2026-12-23）ので、先に取り出して両方戻す。
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function withSubstitute(callable $fn): mixed
    {
        $saved = mb_substitute_character();
        if ($saved === self::SUBSTITUTE) {
            return $fn();
        }

        $savedChar = is_int($saved) ? $saved : static::substituteCharInMode();
        mb_substitute_character(self::SUBSTITUTE);
        try {
            return $fn();
        } finally {
            static::restoreChar($savedChar);
            if (!is_int($saved)) {
                mb_substitute_character($saved);
            }
        }
    }

    /**
     * 置き換え文字を $code に戻す。
     * php.ini の mbstring.substitute_character は範囲外の値（サロゲート・0x10FFFF 超など）も受け付けるが、
     * mb_substitute_character() はその値を ValueError で拒む（修正後レビュー 2026-12-23）。
     * そのときは ini_set で元の値をそのまま戻す。
     */
    private static function restoreChar(int $code): void
    {
        $valid = $code >= 0 && $code <= 0x10FFFF && ($code < 0xD800 || $code > 0xDFFF);
        if ($valid) {
            mb_substitute_character($code);

            return;
        }

        // ini_set が disable_functions で無効、または php_admin_value で固定されているときは戻せない。
        // 例外にはせず ? のまま残す（パッケージの出力は正しい。戻せないのはその環境の制限）
        if (function_exists('ini_set')) {
            ini_set('mbstring.substitute_character', (string) $code);
        }
    }

    /**
     * モード（'none' 等）のときに内部で持っている置き換え文字のコードを返す。
     * 'long' にすると mb_scrub はその文字を出すので、それを読む（PHP 8.2〜8.5 で確認）。
     * 内部の文字が範囲外の値（サロゲート・0x10FFFF 超え）だと正しい文字として出てこない。範囲外の値は
     * mb_substitute_character() では設定できず php.ini からしか入らないので、そのときは ini の値を使う。
     * 呼んだ後のモードは 'long' のままなので、呼び出し元が戻すこと。
     */
    private static function substituteCharInMode(): int
    {
        mb_substitute_character('long');
        $char = mb_scrub("\xFF", 'UTF-8');
        // mb_ord で読めたときだけ使う。mb_check_encoding では判定できない: PHP 8.3 以降は mbstring が作った文字列に
        // 「正しい UTF-8」の印が付き、サロゲートのバイト列（ED A0 80）でも true を返す（mb_ord は false を返す）。
        // mb_ord は空文字で ValueError を投げる
        if ($char !== '') {
            $code = mb_ord($char, 'UTF-8');
            if (is_int($code)) {
                return $code;
            }
        }

        $ini = ini_get('mbstring.substitute_character');
        if (is_string($ini) && preg_match('/\A-?\d+\z/', $ini) === 1) {
            return (int) $ini;
        }

        // どちらでも分からないときは ? とみなす
        return self::SUBSTITUTE;
    }
}
