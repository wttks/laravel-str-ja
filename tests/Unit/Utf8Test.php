<?php

namespace Wttks\StrJa\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wttks\StrJa\EucConverter;
use Wttks\StrJa\JaNormalizer;
use Wttks\StrJa\SjisConverter;
use Wttks\StrJa\Utf8;

/**
 * Utf8（置き換え文字の固定）のテスト。
 * 呼び出し元の mb_substitute_character の設定を、モード名だけでなく内部の文字まで元に戻すこと。
 */
class Utf8Test extends TestCase
{
    /** @var int|string */
    private int|string $saved;

    protected function setUp(): void
    {
        $this->saved = mb_substitute_character();
    }

    protected function tearDown(): void
    {
        // ini の値も起動時に戻す（範囲外の値を ini_set するテストがある）
        ini_restore('mbstring.substitute_character');
        mb_substitute_character(0x3F);
        if (is_string($this->saved) || ($this->saved >= 0 && $this->saved <= 0x10FFFF && ($this->saved < 0xD800 || $this->saved > 0xDFFF))) {
            mb_substitute_character($this->saved);
        }
    }

    /**
     * 内部で持っている置き換え文字（long にしたときに mb_scrub が出す文字）を返す。
     * 呼んだ後のモードは long になる。
     */
    private static function internalChar(): string
    {
        mb_substitute_character('long');

        return mb_scrub("\xFF", 'UTF-8');
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function callProvider(): array
    {
        return [
            'normalize 不正な UTF-8'  => [fn() => JaNormalizer::normalize("A\xFFB")],
            'squish 不正な UTF-8'     => [fn() => JaNormalizer::squish("A\xFFB")],
            'toSjis 正しい ASCII'     => [fn() => SjisConverter::toSjis('A')],
            'toSjis 変換できない文字' => [fn() => SjisConverter::toSjis("A\u{00A9}")],
            'truncateByBytes 切り詰め' => [fn() => SjisConverter::truncateByBytes('ABC', 1)],
            'sjisBytes'               => [fn() => SjisConverter::byteLength('ABC')],
            'toEuc'                   => [fn() => EucConverter::toEuc("A\xFF")],
        ];
    }

    #[Test]
    #[DataProvider('callProvider')]
    public function モードのとき内部の置き換え文字まで元に戻す(callable $call): void
    {
        foreach (['none', 'long', 'entity'] as $mode) {
            mb_substitute_character(0x3013); // 〓
            mb_substitute_character($mode);

            $call();

            $this->assertSame($mode, mb_substitute_character(), $mode);
            $this->assertSame('〓', self::internalChar(), $mode);
        }
    }

    #[Test]
    #[DataProvider('callProvider')]
    public function 数値のとき元に戻す(callable $call): void
    {
        foreach ([0x3013, 0xFFFD, 0x20, 0] as $code) {
            mb_substitute_character($code);

            $call();

            $this->assertSame($code, mb_substitute_character());
        }
    }

    #[Test]
    public function 例外が出ても元に戻す(): void
    {
        mb_substitute_character(0x3013);
        mb_substitute_character('none');
        try {
            Utf8::withSubstitute(function (): never {
                throw new RuntimeException('x');
            });
            $this->fail('例外が出るはず');
        } catch (RuntimeException) {
            // 投げた例外がそのまま届けばよい。設定が戻ったかを下で見る
        }

        $this->assertSame('none', mb_substitute_character());
        $this->assertSame('〓', self::internalChar());
    }

    #[Test]
    public function 入れ子でも内側は常にはてなで外側の設定に戻す(): void
    {
        mb_substitute_character(0x3013);
        mb_substitute_character('entity');

        $inner = Utf8::withSubstitute(fn(): string => Utf8::scrub("\xFF") . mb_scrub("\xFF", 'UTF-8'));

        $this->assertSame('??', $inner);
        $this->assertSame('entity', mb_substitute_character());
        $this->assertSame('〓', self::internalChar());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidIniProvider(): array
    {
        // 範囲外の境界値（範囲内の境界 55295・57344・1114111 は下の数値のテストで見る）
        return [
            'サロゲートの下端' => ['55296'],
            'サロゲートの上端' => ['57343'],
            '0x10FFFF 超え'    => ['1114112'],
            '負の値'           => ['-1'],
        ];
    }

    #[Test]
    #[DataProvider('invalidIniProvider')]
    public function iniの値がmb_substitute_characterで設定できない値でも例外にせず元に戻す(string $ini): void
    {
        ini_set('mbstring.substitute_character', $ini);
        $before = mb_substitute_character();

        $this->assertSame('82a0', bin2hex(SjisConverter::toSjis('あ')));
        $this->assertSame('a?b', JaNormalizer::normalize("a\xFFb"));
        $this->assertSame($before, mb_substitute_character());
    }

    #[Test]
    #[DataProvider('invalidIniProvider')]
    public function iniの値が範囲外でモードのときも内部の置き換え文字まで元に戻す(string $ini): void
    {
        foreach (['none', 'long', 'entity'] as $mode) {
            ini_set('mbstring.substitute_character', $ini);
            mb_substitute_character($mode);
            $before = bin2hex(self::internalChar());
            mb_substitute_character($mode);

            $this->assertSame('82a0', bin2hex(SjisConverter::toSjis('あ')), $mode);
            $this->assertSame('a?b', JaNormalizer::normalize("a\xFFb"), $mode);

            $this->assertSame($mode, mb_substitute_character(), $mode);
            $this->assertSame($before, bin2hex(self::internalChar()), $mode);
        }
    }

    #[Test]
    public function 範囲内の境界値は元に戻す(): void
    {
        foreach ([0xD7FF, 0xE000, 0x10FFFF] as $code) {
            mb_substitute_character($code);
            SjisConverter::toSjis('あ');
            $this->assertSame($code, mb_substitute_character());
        }
    }
}

