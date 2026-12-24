<?php

declare(strict_types=1);

/*
 * This file is part of SolidTrack project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace App\Domain\TimeTracking;

use Override;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One rule an entry breaks. The code is stable, for the API and for tests; the message says why
 * in words, and is translated when shown. A warning is reported but does not stop the change.
 */
final readonly class Violation implements TranslatableInterface
{
    public const string NO_START = 'entry.no_start';

    public const string NO_END = 'entry.no_end';

    public const string ENDS_BEFORE_START = 'entry.ends_before_start';

    public const string TOO_LONG = 'entry.too_long';

    public const string FOREIGN_ITEM = 'entry.foreign_item';

    public const string ARCHIVED_ITEM = 'entry.archived_item';

    public const string INACTIVE_MEMBER = 'entry.inactive_member';

    public const string PROJECT_REQUIRED = 'entry.project_required';

    public const string DESCRIPTION_REQUIRED = 'entry.description_required';

    public const string TAG_REQUIRED = 'entry.tag_required';

    public const string OVERLAP = 'entry.overlap';

    public const string FUTURE_DAY = 'entry.future_day';

    public const string TOO_SHORT = 'entry.too_short';

    public const string DAILY_MAX = 'entry.daily_max';

    public const string LOCKED_PERIOD = 'entry.locked_period';

    public const string TIMER_RUNNING = 'timer.already_running';

    public const string SPLIT_OUTSIDE = 'entry.split_outside';

    public const string NOT_RUNNING = 'timer.not_running';

    /**
     * @param array<string, string|int> $parameters
     */
    private function __construct(
        public string $code,
        public string $message,
        public array $parameters,
        public bool $blocking,
        /**
         * The entry field the rule is about (`startedAt`, `endedAt`, `project`, `description`,
         * `tags`), or null when it is about the entry as a whole.
         */
        public ?string $field,
    ) {
    }

    /**
     * @param array<string, string|int> $parameters
     */
    public static function error(string $code, string $message, array $parameters = [], ?string $field = null): self
    {
        return new self($code, $message, $parameters, blocking: true, field: $field);
    }

    /**
     * @param array<string, string|int> $parameters
     */
    public static function warning(string $code, string $message, array $parameters = [], ?string $field = null): self
    {
        return new self($code, $message, $parameters, blocking: false, field: $field);
    }

    #[Override]
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->message, $this->parameters, locale: $locale);
    }

    /**
     * The message with its parameters filled in, untranslated.
     */
    public function text(): string
    {
        return strtr($this->message, array_map(strval(...), $this->parameters));
    }
}
