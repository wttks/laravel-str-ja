<?php

namespace Wttks\StrJa;

use Normalizer;
use ValueError;

/**
 * UTF-8 ↔ SJIS-win 変換クラス
 *
 * 変換フロー（UTF-8 → SJIS-win）:
 *   1. Unicode NFKC正規化（㈱→(株) 等の互換等価文字を展開）
 *   2. IBM拡張文字・異体字を代替文字に置換（髙→高 等）
 *   3. mb_convert_encoding で SJIS-win に変換
 *
 * パフォーマンス:
 *   strtr / str_replace / preg_replace の3実装をベンチマーク比較済み。
 *   strtr が最速のため採用。
 */
class SjisConverter
{
    /** @var array<string, string>|null キャッシュ済み変換テーブル */
    private static ?array $table = null;

    // =========================================================================
    // 公開 API
    // =========================================================================

    /**
     * UTF-8 文字列を SJIS-win に変換する。
     * 変換前に NFKC 正規化と異体字置換を自動適用する。
     */
    public static function toSjis(string $str): string
    {
        if ($str === '') {
            return '';
        }

        $normalized = static::normalize($str);

        // 変換できない文字は ? にする（mb_substitute_character の設定によらない）
        return Utf8::convertEncoding($normalized, 'SJIS-win', 'UTF-8');
    }

    /**
     * SJIS-win 文字列を UTF-8 に変換する。
     */
    public static function fromSjis(string $str): string
    {
        if ($str === '') {
            return '';
        }

        return mb_convert_encoding($str, 'UTF-8', 'SJIS-win');
    }

    /**
     * SJIS-win への変換前に行う正規化処理のみを実行する。
     * 変換テーブルの確認やデバッグ用途に使用可能。
     */
    public static function normalize(string $str): string
    {
        if ($str === '') {
            return '';
        }

        // 不正な UTF-8 を先に ? に置き換える。そのままだと Normalizer::normalize が false を返し、
        // 正しい部分まで含めて空文字になっていた（2026-12-23 修正）
        $str = Utf8::scrub($str);

        // Step 1: Unicode NFKC 正規化（互換等価を展開）
        // 例: ㈱ → (株)、① → 1、㎝ → cm
        $str = Normalizer::normalize($str, Normalizer::NFKC);

        // Step 2: IBM拡張文字・異体字を代替文字に置換
        $str = strtr($str, static::getTable());

        return $str;
    }

    /**
     * 文字列を SJIS-win に変換したときのバイト数を返す。
     *
     * @param bool $normalize true にすると NFKC 正規化・異体字変換を行ってからバイト数を計算する
     */
    public static function byteLength(string $str, bool $normalize = false): int
    {
        if ($str === '') {
            return 0;
        }

        if ($normalize) {
            $str = static::normalize($str);
        }

        // 不正な UTF-8 も変換できない文字も ? （1バイト）として数える
        return strlen(Utf8::convertEncoding($str, 'SJIS-win', 'UTF-8'));
    }

    /**
     * 文字列を SJIS-win 変換後のバイト数が maxBytes 以内になるよう末尾を切り捨てる。
     * 全角文字（2バイト）の途中では切らない。
     *
     * @param int  $maxBytes  切り捨て後の最大バイト数（SJIS-win換算）
     * @param bool $normalize true にすると NFKC 正規化・異体字変換を行ってから切り捨てる
     */
    public static function truncateByBytes(string $str, int $maxBytes, bool $normalize = false): string
    {
        if ($str === '' || $maxBytes <= 0) {
            return '';
        }

        // 不正な UTF-8 は ? に置き換える。そのままだと、バイト数以内のとき不正なバイトを含む
        // 入力をそのまま返していた（2026-12-23 修正）
        $str = $normalize ? static::normalize($str) : Utf8::scrub($str);

        // 既にバイト数以内なら変換不要
        $sjis = Utf8::convertEncoding($str, 'SJIS-win', 'UTF-8');
        if (strlen($sjis) <= $maxBytes) {
            return $str;
        }

        // UTF-8文字列を1文字ずつ処理し、SJISバイト数が maxBytes に収まる範囲で切り捨てる
        // mb_str_split で Unicode スカラー値単位に分割（結合文字等は考慮しない）
        // 置き換え文字の切り替えは1文字ごとでなくループ全体で1回にする（遅くなるため）
        return Utf8::withSubstitute(function () use ($str, $maxBytes): string {
            $result = '';
            $usedBytes = 0;

            foreach (mb_str_split($str, 1, 'UTF-8') as $char) {
                $charBytes = strlen(mb_convert_encoding($char, 'SJIS-win', 'UTF-8'));

                if ($usedBytes + $charBytes > $maxBytes) {
                    break;
                }

                $result .= $char;
                $usedBytes += $charBytes;
            }

            return $result;
        });
    }

    // =========================================================================
    // ベンチマーク比較用の別実装
    // 通常使用は normalize() / toSjis() を使うこと
    // =========================================================================

    /**
     * str_replace を使った正規化実装（ベンチマーク比較用）
     *
     * @internal
     */
    public static function normalizeWithStrReplace(string $str): string
    {
        if ($str === '') {
            return '';
        }

        // normalize() と同じ条件で比べるため、不正な UTF-8 を先に置き換える
        $str = Normalizer::normalize(Utf8::scrub($str), Normalizer::NFKC);

        $table = static::getTable();

        return str_replace(array_keys($table), array_values($table), $str);
    }

    /**
     * preg_replace を使った正規化実装（ベンチマーク比較用）
     *
     * @internal
     */
    public static function normalizeWithPregReplace(string $str): string
    {
        if ($str === '') {
            return '';
        }

        // normalize() と同じ条件で比べるため、不正な UTF-8 を先に置き換える
        $str = Normalizer::normalize(Utf8::scrub($str), Normalizer::NFKC);

        $table = static::getTable();
        $pattern = '/[' . implode('', array_map('preg_quote', array_keys($table))) . ']/u';
        $replacements = $table;

        return preg_replace_callback($pattern, function (array $m) use ($replacements): string {
            return $replacements[$m[0]] ?? $m[0];
        }, $str) ?? $str;
    }

    // =========================================================================
    // 内部処理
    // =========================================================================

    /**
     * 変換テーブルを返す（初回のみファイルをロードしてキャッシュ）。
     *
     * @return array<string, string>
     */
    protected static function getTable(): array
    {
        if (static::$table === null) {
            static::$table = require __DIR__ . '/Data/IbmExtendedChars.php';
        }

        return static::$table;
    }

    /**
     * テスト用: キャッシュをクリアする。
     *
     * @internal
     */
    public static function clearTableCache(): void
    {
        static::$table = null;
    }
}
