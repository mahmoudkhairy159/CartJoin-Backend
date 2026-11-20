<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Requests\Tenant\Promotion;

use App\Support\JsonFormData;
use Illuminate\Validation\Validator;
use Modules\Promotion\App\Enums\PromotionConditionKind;
use Modules\Promotion\App\Enums\PromotionRewardKind;

trait ValidatesPromotionPayloads
{
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated();
        $original = JsonFormData::original($this);

        foreach (['rules', 'rewards'] as $group) {
            $entries = (array) ($original->{$group} ?? []);
            foreach ($validated[$group] ?? [] as $index => $entry) {
                $payload = $entry['payload_json'] ?? null;
                if (! is_array($payload)) {
                    continue;
                }

                $raw = $entries[$index]->payload_json ?? null;
                $validated[$group][$index]['payload_json'] = JsonFormData::restore(
                    $payload,
                    $raw,
                    $this->normalizedPromotionKeys($group, $entry),
                );
            }
        }

        return data_get($validated, $key, $default);
    }

    /** @return list<string> */
    private function normalizedPromotionKeys(string $group, array $entry): array
    {
        if ($group === 'rules') {
            return match (PromotionConditionKind::fromWire($entry['condition_type'])) {
                PromotionConditionKind::Product => ['product_id', 'product_ids'],
                PromotionConditionKind::CategoryIn => ['categories'],
                PromotionConditionKind::CartTotalAbove => ['threshold', 'amount'],
                default => [],
            };
        }

        return match (PromotionRewardKind::fromWire($entry['reward_type'])) {
            PromotionRewardKind::Percentage => ['value', 'percent'],
            PromotionRewardKind::Fixed => ['amount', 'value', 'currency'],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('rules', []) as $index => $rule) {
                $type = $rule['condition_type'] ?? null;
                if (! is_string($type)) {
                    continue;
                }
                $payload = $rule['payload_json'] ?? [];
                if (! is_array($payload)) {
                    continue;
                }
                $valid = match (PromotionConditionKind::fromWire($type)) {
                    PromotionConditionKind::Product => $this->validProductTargets($payload),
                    PromotionConditionKind::CategoryIn => $this->validIds($payload['categories'] ?? []),
                    PromotionConditionKind::CartTotalAbove => PromotionRewardKind::Fixed->discountValue(['amount' => $payload['threshold'] ?? $payload['amount'] ?? null]) !== null,
                    default => true,
                };
                if (! $valid) {
                    $validator->errors()->add("rules.$index.payload_json", __('promotion::app.invalid-condition-payload'));
                }
            }
            foreach ((array) $this->input('rewards', []) as $index => $reward) {
                $type = $reward['reward_type'] ?? null;
                if (! is_string($type)) {
                    continue;
                }
                $kind = PromotionRewardKind::fromWire($type);
                if (in_array($kind, [PromotionRewardKind::Percentage, PromotionRewardKind::Fixed], true)
                    && $kind->discountValue((array) ($reward['payload_json'] ?? [])) === null) {
                    $validator->errors()->add("rewards.$index.payload_json", __('promotion::app.invalid-reward-payload'));
                }
            }
        }];
    }

    private function validProductTargets(array $payload): bool
    {
        $single = array_key_exists('product_id', $payload);
        $many = array_key_exists('product_ids', $payload);

        return ($single || $many)
            && (! $single || $this->validIds([$payload['product_id']]))
            && (! $many || $this->validIds($payload['product_ids']));
    }

    private function validIds(mixed $ids): bool
    {
        if (! is_array($ids) || ! array_is_list($ids) || $ids === []) {
            return false;
        }
        foreach ($ids as $id) {
            if ((! is_int($id) && ! is_string($id)) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return false;
            }
        }

        return true;
    }
}
