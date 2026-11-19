<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Mail;

use Illuminate\Mail\Mailable;

final class BillingMessage extends Mailable
{
    public function __construct(
        private readonly string $heading,
        private readonly string $body,
        private readonly string $language,
        private readonly ?string $billingUrl = null,
    ) {}

    public function build(): self
    {
        $direction = $this->language === 'ar' ? 'rtl' : 'ltr';
        $action = $this->billingUrl === null ? '' : '<p><a href="'.e($this->billingUrl).'">'.
            e(trans('subscription::notices.review_billing', [], $this->language)).'</a></p>';

        return $this->subject($this->heading)->html(
            '<html lang="'.e($this->language).'" dir="'.$direction.'"><body><p>'.
            nl2br(e($this->body)).'</p>'.$action.'</body></html>',
        );
    }
}
