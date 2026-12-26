<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

interface SellerApplicationsInterface
{
    public function submit(array $data): void;

    public function verify(string $email, string $proof, string $password): void;

    public function pending(): array;

    public function review(string $reference, bool $approve): void;
}
