<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\HealthPackageData;
use Modules\Shared\Billing\Data\HealthPackageItemData;
use Modules\Shared\Billing\Data\HealthPackageTotals;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a health package form and writes its items; a corporate checkup exam group is composed the same way (its
 * items, price and status go through `checkLines()` and `saveItems()`). A package is:
 *
 * - named uniquely (case ignored);
 * - one or more exams (`exam` items: no service, urgent delivery item or Blood Bank charge), each once;
 *
 * and, when saved active (so it can be billed):
 *
 * - its items all active in the catalog;
 * - plus exactly the needles and containers its exams need, as Add Vacuette gives them for an adult
 *   (`CollectionItemsResolver`), else `COLLECTION_ITEMS_MISMATCH`: saving never adds them;
 * - priced at most at what its items cost today (`HealthPackageTotals`), so its discount is never negative.
 *
 * An inactive package skips those, so one the catalog has moved away from can still be deactivated or edited; it is
 * checked again when activated.
 *
 * Its items' rates are not stored: they are the catalog's whenever the package is shown or billed.
 */
final class HealthPackageComposition
{
    public function __construct(private readonly CollectionItemsResolver $collectionItems) {}

    /**
     * The form's items as catalog lines, in form order (`department` loaded).
     *
     * @param  list<HealthPackageItemData>  $items
     * @return list<array{item: TestItem, quantity: int}>
     */
    public function lines(array $items): array
    {
        $catalog = TestItem::query()->with('department')->findMany(array_column($items, 'testItemId'))->keyBy('id');

        return array_map(
            fn (HealthPackageItemData $item): array => ['item' => $catalog[$item->testItemId], 'quantity' => $item->quantity],
            $items,
        );
    }

    /**
     * @return list<array{item: TestItem, quantity: int}> the checked lines, to save with `saveItems()`
     *
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    public function check(?HealthPackage $package, HealthPackageData $data): array
    {
        $lines = $this->lines($data->items);

        $this->checkLines($lines, $data->isActive, $data->packagePrice, ['name' => $this->nameError($package, $data->name)]);

        return $lines;
    }

    /**
     * The rules on a package's (or exam group's) items and price, every rule but its name's: the form's other field
     * errors (`$otherErrors`, null when none) are reported with the items' in one validation error.
     *
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     * @param  array<string, string|null>  $otherErrors
     *
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    public function checkLines(array $lines, bool $isActive, int $packagePrice, array $otherErrors = []): void
    {
        $errors = array_filter([
            ...$otherErrors,
            ...$this->itemErrors($lines),
            ...($isActive ? $this->inactiveItemErrors($lines) : []),
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (! $isActive) {
            return;
        }

        if (! $this->collectionItems->matches($lines, forInfant: false)) {
            throw new CollectionItemsMismatch;
        }

        $totals = HealthPackageTotals::of($lines, $packagePrice);

        if ($totals->isPricedAboveTotal()) {
            throw ValidationException::withMessages([
                'package_price' => sprintf('The price can be at most %s tk, what its items cost today.', number_format($totals->totalAmount / 100, 2)),
            ]);
        }
    }

    /**
     * Makes `$lines` the package's (or exam group's) items, in order: items no longer on the form are taken off, the
     * rest updated.
     *
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     */
    public function saveItems(HealthPackage|CorporateCheckupGroup $package, array $lines): void
    {
        $package->items()->whereNotIn('test_item_id', array_map(fn (array $line): int => $line['item']->id, $lines))->delete();

        foreach ($lines as $index => ['item' => $item, 'quantity' => $quantity]) {
            $package->items()->updateOrCreate(['test_item_id' => $item->id], ['quantity' => $quantity, 'position' => $index + 1]);
        }

        $package->unsetRelation('items');
    }

    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     * @return array<string, string>
     */
    private function inactiveItemErrors(array $lines): array
    {
        $errors = [];

        foreach ($lines as $index => ['item' => $item]) {
            if (! $item->is_active) {
                $errors["items.{$index}.test_item_id"] = "{$item->name} is inactive in the catalog; take it out or save it inactive.";
            }
        }

        return $errors;
    }

    private function nameError(?HealthPackage $package, string $name): ?string
    {
        $taken = HealthPackage::query()
            ->withTrashed()
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($package !== null, fn ($query) => $query->whereKeyNot($package->id))
            ->exists();

        return $taken ? 'Another package already has this name.' : null;
    }

    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     * @return array<string, string>
     */
    private function itemErrors(array $lines): array
    {
        $errors = [];
        $hasExam = false;

        foreach ($lines as $index => ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind === TestItemKind::Consumable) {
                continue;
            }

            if ($item->kind !== TestItemKind::Exam) {
                $errors["items.{$index}.test_item_id"] = "{$item->name} is not an exam; only exams can be added.";

                continue;
            }

            $hasExam = true;

            if ($quantity !== 1) {
                $errors["items.{$index}.quantity"] = "{$item->name} can be added once.";
            }
        }

        if (! $hasExam) {
            $errors['items'] = 'Add at least one exam.';
        }

        return $errors;
    }
}
