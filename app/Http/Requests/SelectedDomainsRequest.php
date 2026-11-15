<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The rows a bulk action applies to: 1–200 distinct ids (T9). Ownership is enforced by the query (T1).
 */
final class SelectedDomainsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $max = config()->integer('watchlist.limits.selected_ids');
        $rules = ['ids' => ['required', 'array', 'min:1', "max:{$max}"]];
        $ids = $this->input('ids');

        // The per-item rules ("distinct" compares every pair) run only once the list is within its size.
        if (is_array($ids) && count($ids) <= $max) {
            $rules['ids.*'] = ['integer', 'distinct'];
        }

        return $rules;
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        $validated = $this->validated('ids');
        $ids = [];

        foreach (is_array($validated) ? $validated : [] as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
