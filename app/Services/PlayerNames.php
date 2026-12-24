<?php
namespace App\Services;
// Names shown on the public boards and puzzle pages, wherever they are typed: in the game or on the website.
class PlayerNames
{
    // Control characters, line breaks, private-use characters and the marks that reverse the text around them.
    private const UNSAFE = '/[\p{Cc}\p{Zl}\p{Zp}\p{Co}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    public static function rules(): array
    {
        return ['name' => ['bail', 'required', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) {
            $plain = preg_replace('/[^a-z]/', '', strtr(strtolower((string) $value), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's']));
            foreach (config('leaderboard.blocked_names', []) as $word) if (str_contains($plain, $word)) { $fail('Please choose a different name.'); return; }
            // At least one character that shows. preg_match gives false for text that isn't UTF-8, which is refused too.
            if (preg_match(self::UNSAFE, trim($value)) !== 0 || preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $value) !== 1) $fail('Please use letters, numbers and ordinary symbols.');
        }]];
    }
}
