<?php
declare(strict_types=1);

/** Деньги хранятся в копейках; здесь – вывод и разбор ввода пользователя. */
final class Money
{
    public static function fmt(int $kop): string
    {
        return number_format($kop / 100, 2, ',', "\u{00A0}");
    }

    /** Разбирает «1 234,50», «1234.5», «10»; возвращает копейки или null при неверном формате. */
    public static function parse(string $s): ?int
    {
        $s = str_replace(["\u{00A0}", ' '], '', trim($s));
        $s = str_replace(',', '.', $s);
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $s, $m)) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
