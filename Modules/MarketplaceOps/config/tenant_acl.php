<?php

declare(strict_types=1);

return ['marketplace-operations' => ['name' => 'marketplaceops::app.acl.group', 'sort' => 95, 'permissions' => [
    ['key' => 'marketplace-operations.show', 'name' => 'marketplaceops::app.acl.show'],
    ['key' => 'marketplace-policies.publish', 'name' => 'marketplaceops::app.acl.publish'],
    ['key' => 'marketplace-cases.create', 'name' => 'marketplaceops::app.acl.create'],
    ['key' => 'marketplace-cases.review', 'name' => 'marketplaceops::app.acl.review'],
]]];
