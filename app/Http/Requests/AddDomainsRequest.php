<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Watchlist\DomainListParser;
use App\Watchlist\DomainName;
use App\Watchlist\ParsedDomainList;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The paste is capped in size before it's parsed, then parsed once, here (T9).
 */
final class AddDomainsRequest extends FormRequest
{
    private ?ParsedDomainList $parsed = null;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'paste' => ['required', 'string', 'max:' . config()->integer('watchlist.limits.paste_characters')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $characters = number_format(config()->integer('watchlist.limits.paste_characters'));

        return [
            'paste.max' => "That's more than {$characters} characters. Paste fewer domains at a time.",
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $error = $this->wholePasteError($this->parsedList());

                if ($error !== null) {
                    $validator->errors()->add('paste', $error);
                }
            },
        ];
    }

    public function parsedList(): ParsedDomainList
    {
        return $this->parsed ??= (new DomainListParser())->parse(
            $this->string('paste')->value(),
            array_values(array_filter(config()->array('watchlist.extensions'), 'is_string')),
        );
    }

    private function owner(): User
    {
        $user = $this->user();

        if (! $user instanceof User) {
            throw new AuthenticationException();
        }

        return $user;
    }

    private function wholePasteError(ParsedDomainList $list): ?string
    {
        $perPaste = config()->integer('watchlist.limits.domains_per_paste');
        $perUser = config()->integer('watchlist.limits.domains_per_user');

        if ($list->entryCount > $perPaste) {
            return "Paste up to {$perPaste} domains at a time (you pasted {$list->entryCount}).";
        }

        $names = array_map(fn(DomainName $name): string => $name->name, $list->names);
        $listed = $this->owner()->watchedDomains()->count();
        $new = count($names) - $this->owner()->watchedDomains()->whereIn('name', $names)->count();

        if ($listed + $new > $perUser) {
            $verb = $new === 1 ? 'is' : 'are';

            return "This would take your list over {$perUser} domains (you have {$listed}, and {$new} {$verb} new).";
        }

        return null;
    }
}
