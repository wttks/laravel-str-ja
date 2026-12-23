<?php

namespace Wttks\StrJa;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class StrJaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // 翻訳ファイルの登録
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'str-ja');

        // 翻訳ファイルのパブリッシュ設定
        $this->publishes([
            __DIR__ . '/../lang' => $this->app->langPath('vendor/str-ja'),
        ], 'str-ja-lang');

        // バリデーションルールの登録
        $this->registerValidationRules();

        // UTF-8 → SJIS-win 変換（正規化込み）
        Str::macro('toSjis', function (string $str): string {
            return SjisConverter::toSjis($str);
        });

        // SJIS-win → UTF-8 変換
        Str::macro('fromSjis', function (string $str): string {
            return SjisConverter::fromSjis($str);
        });

        // SJIS-win変換前の正規化のみ実行（変換はしない）
        Str::macro('normalizeForSjis', function (string $str): string {
            return SjisConverter::normalize($str);
        });

        // SJIS-win に変換したときのバイト数を返す
        // normalize: true にすると正規化後のバイト数を返す
        Str::macro('sjisBytes', function (string $str, bool $normalize = false): int {
            return SjisConverter::byteLength($str, $normalize);
        });

        // UTF-8 → eucJP-win 変換（正規化込み）
        Str::macro('toEuc', function (string $str): string {
            return EucConverter::toEuc($str);
        });

        // eucJP-win → UTF-8 変換
        Str::macro('fromEuc', function (string $str): string {
            return EucConverter::fromEuc($str);
        });

        // eucJP-win変換前の正規化のみ実行（変換はしない）
        Str::macro('normalizeForEuc', function (string $str): string {
            return EucConverter::normalize($str);
        });

        // 日本語文字列の正規化
        // - 不可視制御文字・BOM を削除（常時）
        // - 半角カナ → 全角カナ（濁音・半濁音を1文字に結合）
        // - 全角ASCII（英数字・記号）→ 半角
        // - punctuation: true で一般句読点を ASCII 相当に変換
        // - compat: false で互換等価文字（① ℃ ㈱ ㎝ ～）を展開しない（全角ASCII→半角はする）
        Str::macro('normalizeJa', function (string $str, bool $punctuation = false, bool $compat = true): string {
            return JaNormalizer::normalize($str, $punctuation, $compat);
        });

        // カタカナ（全角・半角）→ ひらがな変換
        Str::macro('toHiragana', function (string $str): string {
            return KanaConverter::toHiragana($str);
        });

        // ひらがな・半角カナ → 全角カタカナ変換
        Str::macro('toKatakana', function (string $str): string {
            return KanaConverter::toKatakana($str);
        });

        // 文字列のエンコーディングを判定して返す（'UTF-8' / 'SJIS-win' / 'eucJP-win' / 'ASCII' / false）
        Str::macro('detectEncoding', function (string $str): string|false {
            return EncodingDetector::detectEncoding($str);
        });

        // 文字列が UTF-8 かどうか判定する（ASCIIのみも true）
        Str::macro('isUtf8', function (string $str): bool {
            return EncodingDetector::isUtf8($str);
        });

        // 文字列が SJIS-win かどうか判定する（ASCIIのみも true）
        Str::macro('isSjis', function (string $str): bool {
            return EncodingDetector::isSjis($str);
        });

        // 文字列が eucJP-win かどうか判定する（ASCIIのみも true）
        Str::macro('isEuc', function (string $str): bool {
            return EncodingDetector::isEuc($str);
        });

        // 文字列が ASCII のみで構成されているか判定する
        Str::macro('isAscii', function (string $str): bool {
            return EncodingDetector::isAscii($str);
        });

        // トラブルの原因となる文字（ASCII制御文字・Unicode不可視文字・BOM等）が含まれるか判定
        Str::macro('hasTroubleChars', function (string $str): bool {
            return JaNormalizer::hasTroubleChars($str);
        });

        // トラブルの原因となる文字を削除する
        Str::macro('removeTroubleChars', function (string $str): string {
            return JaNormalizer::removeTroubleChars($str);
        });

        // トラブル文字を削除し、連続した空白（全角・半角・特殊スペース等）を
        // 半角スペース1つに正規化し、前後をトリムして返す
        Str::macro('squishJa', function (string $str): string {
            return JaNormalizer::squish($str);
        });

        // 日本語入力値の総合サニタイズ。
        // 半角カナ→全角・全角ASCII→半角（NFKC）・連続空白の正規化・前後トリムを一括実行。
        // punctuation: true で一般句読点も ASCII 相当に変換する。
        // compat: false で互換等価文字（① ℃ ㈱ ㎝ ～）を展開しない（人が読む文章の保存用）。
        Str::macro('sanitizeJa', function (string $str, bool $punctuation = false, bool $compat = true): string {
            return JaNormalizer::sanitize($str, $punctuation, $compat);
        });

        // 全角・半角・特殊スペースで文字列を単語に分割する
        // \p{Z}（全角スペース・NBSP・細いスペース等）・\s・ゼロ幅スペースに対応
        Str::macro('splitWords', function (string $str): array {
            return JaNormalizer::splitByWhitespace($str);
        });

        // 文字幅を返す（全角=2、半角=1）
        // mb_strwidth() のラッパー。半角カナは 1 としてカウントする
        Str::macro('strWidth', function (string $str): int {
            return mb_strwidth($str, 'UTF-8');
        });

        // SJIS-win 変換後のバイト数が maxBytes 以内になるよう末尾を切り捨てる
        // 全角文字（2バイト）の途中では切らない
        // normalize: true にすると正規化後の文字列に対して切り捨てる
        Str::macro('truncateSjis', function (string $str, int $maxBytes, bool $normalize = false): string {
            return SjisConverter::truncateByBytes($str, $maxBytes, $normalize);
        });

        // 文字列全体がひらがなか判定（長音符・中点を許容）
        Str::macro('isHiragana', function (string $str): bool {
            return CharTypeChecker::isHiragana($str);
        });

        // 文字列全体が全角カタカナか判定（長音符・中点を許容）
        Str::macro('isKatakana', function (string $str): bool {
            return CharTypeChecker::isKatakana($str);
        });

        // ひらがなを含むか判定
        Str::macro('hasHiragana', function (string $str): bool {
            return CharTypeChecker::hasHiragana($str);
        });

        // 全角カタカナを含むか判定
        Str::macro('hasKatakana', function (string $str): bool {
            return CharTypeChecker::hasKatakana($str);
        });

        // 漢字を含むか判定
        Str::macro('hasKanji', function (string $str): bool {
            return CharTypeChecker::hasKanji($str);
        });

        // 日本語文字（ひらがな・カタカナ・漢字）を含むか判定
        Str::macro('hasJapanese', function (string $str): bool {
            return CharTypeChecker::hasJapanese($str);
        });

        // フリガナとして有効か判定（空白を許容）
        // mode: 'both'（デフォルト）/ 'hiragana' / 'katakana'
        Str::macro('isFurigana', function (string $str, string $mode = 'both'): bool {
            return CharTypeChecker::isFurigana($str, $mode);
        });
    }

    // =========================================================================
    // バリデーションルール登録
    // =========================================================================

    /**
     * カスタムバリデーションルールを登録する。
     *
     * 使用例:
     *   'furigana' => ['required', 'is_katakana']
     *   'name'     => ['required', 'no_unsafe_chars']
     *   'body'     => ['required', 'is_utf8']
     */
    private function registerValidationRules(): void
    {
        $rules = [
            // 文字種判定
            'is_hiragana'     => fn($attr, $val) => CharTypeChecker::isHiragana((string) $val),
            'has_hiragana'    => fn($attr, $val) => CharTypeChecker::hasHiragana((string) $val),
            'is_katakana'     => fn($attr, $val) => CharTypeChecker::isKatakana((string) $val),
            'has_katakana'    => fn($attr, $val) => CharTypeChecker::hasKatakana((string) $val),
            'has_japanese'    => fn($attr, $val) => CharTypeChecker::hasJapanese((string) $val),
            'has_kanji'       => fn($attr, $val) => CharTypeChecker::hasKanji((string) $val),
            // エンコーディング判定
            'is_utf8'         => fn($attr, $val) => EncodingDetector::isUtf8((string) $val),
            'is_sjis'         => fn($attr, $val) => EncodingDetector::isSjis((string) $val),
            'is_euc'          => fn($attr, $val) => EncodingDetector::isEuc((string) $val),
            // フリガナ（空白許容、引数で文字種を絞り込み可能）
            // 引数なし: ひらがな・カタカナどちらでもOK
            // :hiragana  → ひらがなのみ
            // :katakana  → カタカナのみ
            'is_furigana'     => fn($attr, $val, $params) => CharTypeChecker::isFurigana(
                (string) $val,
                $params[0] ?? 'both'
            ),
            // 単語数（空白区切り）の検証
            // word_count:5      → ちょうど5単語
            // min_word_count:3  → 3単語以上
            // max_word_count:10 → 10単語以下
            'word_count'      => fn($attr, $val, $params) => JaNormalizer::countWords((string) $val) === (int) ($params[0] ?? 0),
            'min_word_count'  => fn($attr, $val, $params) => JaNormalizer::countWords((string) $val) >= (int) ($params[0] ?? 0),
            'max_word_count'  => fn($attr, $val, $params) => JaNormalizer::countWords((string) $val) <= (int) ($params[0] ?? 0),
        ];

        foreach ($rules as $name => $callback) {
            Validator::extend($name, $callback, (string) trans("str-ja::validation.{$name}"));
        }

        // 安全でない文字が含まれていないこと（含まれていたら失敗）
        // 空の値にも走るルール（implicit）として登録する。Laravel は trim して空になる値には
        // 通常のルールを走らせず、PHP の trim は NUL・垂直タブも除くので、"\x00" だけの入力が通っていた（2026-12-23）
        Validator::extendImplicit(
            'no_unsafe_chars',
            fn($attr, $val) => static::isSafeValue($val),
            (string) trans('str-ja::validation.no_unsafe_chars')
        );

        // エラーメッセージのプレースホルダー置換
        Validator::replacer('word_count', fn($msg, $attr, $rule, $params) => str_replace(':count', $params[0] ?? '', $msg));
        Validator::replacer('min_word_count', fn($msg, $attr, $rule, $params) => str_replace(':min', $params[0] ?? '', $msg));
        Validator::replacer('max_word_count', fn($msg, $attr, $rule, $params) => str_replace(':max', $params[0] ?? '', $msg));
    }

    /**
     * no_unsafe_chars の判定。
     *   - null（キーが無い・nullable の空）は通す。必須かどうかは required で見る
     *   - 文字列にできない値（配列・__toString の無いオブジェクト）は失敗（例外にしない）
     *   - 不正な UTF-8 も失敗（2026-12-23）。hasTroubleChars は不正な UTF-8 そのものを
     *     トラブル文字と見ないので、ここで別に判定する
     */
    private static function isSafeValue(mixed $val): bool
    {
        if ($val === null) {
            return true;
        }
        if (!is_scalar($val) && !$val instanceof \Stringable) {
            return false;
        }

        // 文字列にするのは1回だけ（2回するとその間に値が変わりうる）
        $str = (string) $val;

        return mb_check_encoding($str, 'UTF-8') && !JaNormalizer::hasTroubleChars($str);
    }
}
