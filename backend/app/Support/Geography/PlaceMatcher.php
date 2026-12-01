<?php

declare(strict_types=1);

namespace App\Support\Geography;

use App\Models\Commune;
use App\Models\District;
use App\Models\Province;
use App\Models\Village;
use Illuminate\Support\Collection;

/**
 * Finds the place an imported Excel row names: Province, District, Commune
 * (and optionally Village), each by Khmer name, Latin name or code, looked
 * up inside the one above it (codes are not prefix-consistent). Lists are
 * loaded once per parent, so a long file stays quick.
 */
final class PlaceMatcher
{
    /** The kinds of place written before a name. */
    private const KINDS = '(?:រាជធានី|ខេត្ត|ខណ្ឌ|ស្រុក|ក្រុង|សង្កាត់|ឃុំ)';

    /** @var Collection<int, Province>|null */
    private ?Collection $provinces = null;

    /** @var array<string, Collection<int, mixed>> */
    private array $children = [];

    /**
     * The row's place ids, or a message saying which name was not found.
     *
     * @param  array<string, mixed>  $values
     * @return array{province_id: int, district_id: int, commune_id: int, village_id: int|null}|string
     */
    public function find(array $values): array|string
    {
        $this->provinces ??= Province::query()->get(['id', 'code', 'name_km', 'name_latin']);

        $province = $this->match($this->provinces, $values['province'] ?? null);
        if ($province === null) {
            return __('party.import.notFound', ['level' => __('party.levels.province'), 'name' => (string) ($values['province'] ?? '')]);
        }
        $district = $this->match($this->childrenOf(District::class, 'province_id', $province->id), $values['district'] ?? null);
        if ($district === null) {
            return __('party.import.notFound', ['level' => __('party.levels.district'), 'name' => (string) ($values['district'] ?? '')]);
        }
        $commune = $this->match($this->childrenOf(Commune::class, 'district_id', $district->id), $values['commune'] ?? null);
        if ($commune === null) {
            return __('party.import.notFound', ['level' => __('party.levels.commune'), 'name' => (string) ($values['commune'] ?? '')]);
        }
        $village = null;
        if (($values['village'] ?? null) !== null) {
            $village = $this->match($this->childrenOf(Village::class, 'commune_id', $commune->id), $values['village']);
            if ($village === null) {
                return __('party.import.notFound', ['level' => __('party.levels.village'), 'name' => (string) $values['village']]);
            }
        }

        return ['province_id' => $province->id, 'district_id' => $district->id, 'commune_id' => $commune->id, 'village_id' => $village?->id];
    }

    /**
     * The commune a title ends with, like "…សង្កាត់ពញាពន់ ខណ្ឌព្រែកព្នៅ
     * រាជធានីភ្នំពេញ" (Khmer names, with or without the kind of place, after
     * an executive committee's name or not). Null unless exactly one fits.
     *
     * @return array{province_id: int, district_id: int, commune_id: int}|null
     */
    public function findInTitle(string $title): ?array
    {
        $this->provinces ??= Province::query()->get(['id', 'code', 'name_km', 'name_latin']);
        $found = [];
        foreach ($this->endings($this->provinces, $this->compact($title)) as [$province, $beforeProvince]) {
            foreach ($this->endings($this->childrenOf(District::class, 'province_id', $province->id), $beforeProvince) as [$district, $beforeDistrict]) {
                // The whole name must match: never a commune whose name only ends the same way.
                $name = preg_replace('/^គណៈកម្មាធិការប្រតិបត្តិ/u', '', $beforeDistrict) ?? '';
                foreach ($this->childrenOf(Commune::class, 'district_id', $district->id) as $commune) {
                    if ($name !== '' && $this->bare((string) $commune->name_km) === $this->bare($name)) {
                        $found[] = ['province_id' => $province->id, 'district_id' => $district->id, 'commune_id' => $commune->id];
                    }
                }
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }

    /** The district's commune with this Khmer name, with or without the kind of place; null unless exactly one fits. */
    public function communeIn(int $districtId, string $name): ?int
    {
        $found = $this->childrenOf(Commune::class, 'district_id', $districtId)
            ->filter(fn ($c) => $this->bare((string) $c->name_km) === $this->bare($name));

        return $found->count() === 1 ? $found->first()->id : null;
    }

    /**
     * The commune's village with this Khmer name, with or without ភូមិ, and
     * with either way of typing the sign in កណ្តាល / កណ្ដាល; null unless
     * exactly one fits.
     */
    public function villageIn(int $communeId, string $name): ?int
    {
        $key = fn (string $text) => str_replace('្ដ', '្ត', preg_replace('/^ភូមិ/u', '', $this->compact($text)) ?? '');
        $wanted = $key($name);
        $found = $this->childrenOf(Village::class, 'commune_id', $communeId)
            ->filter(fn ($v) => $wanted !== '' && $key((string) $v->name_km) === $wanted);

        return $found->count() === 1 ? $found->first()->id : null;
    }

    /**
     * The places the text ends with, each with the text before it.
     *
     * @param  Collection<int, mixed>  $places
     * @return list<array{0: mixed, 1: string}>
     */
    private function endings(Collection $places, string $text): array
    {
        $found = [];
        foreach ($places as $place) {
            $name = $this->bare((string) $place->name_km);
            if ($name !== '' && str_ends_with($text, $name)) {
                $found[] = [$place, preg_replace('/'.self::KINDS.'$/u', '', substr($text, 0, -strlen($name))) ?? ''];
            }
        }

        return $found;
    }

    /** The name without the kind of place before it, or spaces. */
    private function bare(string $name): string
    {
        $compact = $this->compact($name);

        return preg_replace('/^'.self::KINDS.'/u', '', $compact) ?: $compact;
    }

    /** No spaces or zero-width characters. */
    private function compact(string $text): string
    {
        return preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $text) ?? '';
    }

    /**
     * @param  class-string<Model>  $model
     * @return Collection<int, mixed>
     */
    private function childrenOf(string $model, string $parentKey, int $parentId): Collection
    {
        return $this->children[$model.':'.$parentId] ??= $model::query()->where($parentKey, $parentId)->get(['id', 'code', 'name_km', 'name_latin']);
    }

    /** The place whose code, Khmer name or Latin name is `$value` (any case, extra spaces ignored). */
    private function match(Collection $places, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $wanted = $this->normal((string) $value);

        return $places->first(fn ($p) => $this->normal((string) $p->code) === $wanted
            || $this->normal((string) $p->name_km) === $wanted
            || $this->normal((string) $p->name_latin) === $wanted);
    }

    private function normal(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }
}
