<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\TravelerRepository;

/**
 * Neteja les notes de valoració abans d'enviar-les a Claude (cap dada personal fora del servidor):
 * treu els noms dels viatgers, dels membres i de la família, correus, telèfons i enllaços, i retalla el text.
 * El formulari ja demana que no s'hi posin noms; això és la segona barrera.
 */
final class NoteSanitizer
{
    public const MAX_LENGTH = 300;

    /** Paraules habituals dels noms de família que no són dades personals. */
    private const KEEP = ['família', 'familia', 'family', 'casa', 'els', 'les', 'los', 'las', 'del', 'dels'];

    /** @var list<string> */
    private array $names;

    /** @param list<string>|null $names Noms a treure; null: els de la família activa */
    public function __construct(?array $names = null)
    {
        $this->names = $names ?? self::familyNames();
    }

    public function clean(string $note): string
    {
        $text = preg_replace('/\s+/u', ' ', $note) ?? '';
        $text = preg_replace('~https?://\S+|www\.\S+~iu', '', $text) ?? '';
        $text = preg_replace('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u', '', $text) ?? '';
        $text = preg_replace('/(?<!\d)(?:\+?\d[\d .-]{7,}\d)(?!\d)/u', '', $text) ?? '';
        foreach ($this->words() as $word) {
            $text = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/iu', '', $text) ?? '';
        }
        $text = trim(preg_replace('/\s{2,}/u', ' ', preg_replace('/\s+([,.;:!?])/u', '$1', $text) ?? '') ?? '');
        $text = trim($text, " ,;:-");
        return mb_substr($text, 0, self::MAX_LENGTH);
    }

    /**
     * Paraules dels noms (de més llarga a més curta, per no deixar trossos). Les de menys de 3 lletres no
     * es treuen: serien massa genèriques (p. ex. «de», «la»).
     *
     * @return list<string>
     */
    private function words(): array
    {
        $words = [];
        foreach ($this->names as $name) {
            foreach (preg_split('/[\s,.\-\'’]+/u', $name) ?: [] as $w) {
                if (mb_strlen($w) >= 3 && !in_array(mb_strtolower($w), self::KEEP, true)) {
                    $words[mb_strtolower($w)] = $w;
                }
            }
        }
        $list = array_values($words);
        usort($list, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        return $list;
    }

    /** @return list<string> Noms dels viatgers, dels membres i de la família activa */
    private static function familyNames(): array
    {
        $familyId = FamilyContext::require()->familyId;
        $rows = array_merge(
            array_map(static fn (string $n): array => ['n' => $n], (new TravelerRepository())->names()),
            Db::all('SELECT u.name AS n FROM family_user fu JOIN users u ON u.id = fu.user_id WHERE fu.family_id = ?', [$familyId]),
            Db::all("SELECT name AS n FROM families WHERE id = ? UNION ALL SELECT share_display_name FROM families WHERE id = ? AND share_display_name IS NOT NULL", [$familyId, $familyId]),
        );
        return array_values(array_filter(array_map(static fn (array $r): string => trim((string) $r['n']), $rows), static fn (string $n): bool => $n !== ''));
    }
}
