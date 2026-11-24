<?php

declare(strict_types=1);

use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Providers\ConsoleServiceProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Module Namespace
    |--------------------------------------------------------------------------
    |
    | Default module namespace.
    |
    */
    'namespace' => 'Modules',

    /*
    |--------------------------------------------------------------------------
    | Module Stubs
    |--------------------------------------------------------------------------
    |
    | Default module stubs.
    |
    */
    'stubs' => [
        'enabled' => false,
        'path' => base_path('vendor/nwidart/laravel-modules/src/Commands/stubs'),
        'files' => [
            'routes/web' => 'routes/web.php',
            'routes/api' => 'routes/api.php',
            'views/index' => 'resources/views/index.blade.php',
            'views/master' => 'resources/views/components/layouts/master.blade.php',
            'scaffold/config' => 'config/config.php',
            'composer' => 'composer.json',
            'assets/js/app' => 'resources/assets/js/app.js',
            'assets/sass/app' => 'resources/assets/sass/app.scss',
            'vite' => 'vite.config.js',
            'package' => 'package.json',
        ],
        'replacements' => [
            /**
             * Define custom replacements for each section.
             * You can specify a closure for dynamic values.
             *
             * Example:
             *
             * 'composer' => [
             *      'CUSTOM_KEY' => fn (\Nwidart\Modules\Generators\ModuleGenerator $generator) => $generator->getModule()->getLowerName() . '-module',
             *      'CUSTOM_KEY2' => fn () => 'custom text',
             *      'LOWER_NAME',
             *      'STUDLY_NAME',
             *      // ...
             * ],
             *
             * Note: Keys should be in UPPERCASE.
             */
            'routes/web' => ['LOWER_NAME', 'STUDLY_NAME', 'PLURAL_LOWER_NAME', 'KEBAB_NAME', 'MODULE_NAMESPACE', 'CONTROLLER_NAMESPACE'],
            'routes/api' => ['LOWER_NAME', 'STUDLY_NAME', 'PLURAL_LOWER_NAME', 'KEBAB_NAME', 'MODULE_NAMESPACE', 'CONTROLLER_NAMESPACE'],
            'vite' => ['LOWER_NAME', 'STUDLY_NAME', 'KEBAB_NAME'],
            'json' => ['LOWER_NAME', 'STUDLY_NAME', 'KEBAB_NAME', 'MODULE_NAMESPACE', 'PROVIDER_NAMESPACE'],
            'views/index' => ['LOWER_NAME'],
            'views/master' => ['LOWER_NAME', 'STUDLY_NAME', 'KEBAB_NAME'],
            'scaffold/config' => ['STUDLY_NAME'],
            'composer' => [
                'LOWER_NAME',
                'STUDLY_NAME',
                'VENDOR',
                'AUTHOR_NAME',
                'AUTHOR_EMAIL',
                'MODULE_NAMESPACE',
                'PROVIDER_NAMESPACE',
                'APP_FOLDER_NAME',
            ],
        ],
        'gitkeep' => true,
    ],
    'paths' => [
        /*
        |--------------------------------------------------------------------------
        | Modules path
        |--------------------------------------------------------------------------
        |
        | This path is used to save the generated module.
        | This path will also be added automatically to the list of scanned folders.
        |
        */
        'modules' => base_path('Modules'),

        /*
        |--------------------------------------------------------------------------
        | Module Boot Order
        |--------------------------------------------------------------------------
        |
        | Modules are booted (and migrated) in the exact order listed below.
        | The order is a topological sort of the DATABASE-level dependency
        | graph: a module only appears AFTER every module whose tables it
        | references via foreign key, so that `module:migrate-fresh-ordered`
        | never hits a "referenced table does not exist" error.
        |
        | NOTE on Core/Notification/Admin:
        |   Core's `tags`, `import_jobs`, `import_row_errors`, `export_jobs`
        |   and Notification's `admin_fcm_tokens` carry hard FKs into the
        |   `admins`/`tenants` tables. At the DB level this makes Core depend
        |   on Admin and Tenant, and Notification depend on Admin — which is
        |   why Admin and Tenant are listed BEFORE Core/Notification here,
        |   even though the service-provider layering in dependency-map.md
        |   treats Core as base infrastructure. The migration order must
        |   satisfy the FK constraints; service-provider boot order is a
        |   separate concern handled by each module's provider.
        |
        | Modules without migrations (Auth, Branch, Dashboard,
        | RecommendationEngine, Search) are interleaved at the position dictated by their
        | service-provider deps.
        |
        | NOTE (2026-07): the duplicate `CommerceReport` and `StoreCreditWallet`
        | directories were consolidated — `Reports` is the canonical analytics
        | module (owns `commerce_report_snapshots`), and `Wallet` is the
        | canonical store-credit module (owns `wallet_accounts`,
        | `wallet_ledger_entries`, `wallet_holds`).
        |
        */
        'module_order' => [
            // ---- Layer 0: no DB dependencies ----
            'Admin',       // admins, roles (only intra-module FKs)
            'Area',        // countries, states, cities
            'Currency',    // currencies; adds countries.currency_id FK

            // ---- Layer 1: depend on Area/Currency ----
            'Tenant',      // tenants -> Currency, Area; tenant_* tables
            'TenantAdmin', // tenant roles/admins and their export/notification tables

            // ---- Layer 2: depend on Admin/Tenant ----
            'Core',        // tags -> admins; import/export -> tenants
            'User',        // users -> admins, tenants
            'Notification', // admin_fcm_tokens -> admins; marketing consents -> users

            // ---- Layer 3: foundation-adjacent (no FK deps beyond Layer 1/2) ----
            'Auth',        // no migrations
            'Vendor',      // -> Tenant
            'Settings',    // feature overrides -> Vendor and User relationships
            'VendorAdmin', // no migrations

            // ---- Layer 4: catalog & content (depend on Tenant) ----
            'Category',    // -> Tenant
            'Brand',       // -> Tenant
            'Cms',         // -> Tenant
            'Faqs',        // -> Tenant
            'Seo',         // -> Tenant

            // ---- Layer 5: product core ----
            'Product',     // -> Tenant

            // ---- Layer 6: product extensions ----
            // Note: variants live inside the Product module (product_variants table).
            'Pricing',        // -> Product (product_variants), Tenant
            'Search',         // no migrations

            // ---- Layer 7: promotions & storefront (depend on Tenant) ----
            'Banner',      // -> Tenant
            'FlashSale',   // -> Tenant
            'Promotion',   // -> Tenant
            'Storefront',  // -> Tenant
            'Review',      // -> Tenant, User
            'Wishlist',    // -> Tenant, User
            'Coupon',      // -> Tenant

            // ---- Layer 8: operations (depend on Tenant) ----
            'Inventory',   // -> Tenant
            'Shipping',    // -> Tenant
            'Tax',         // -> Tenant, User
            'Commission',  // -> Tenant

            // ---- Layer 9: cart & loyalty ----
            'Cart',              // -> Tenant, User, Currency
            'Loyalty',           // -> Tenant, User

            // ---- Layer 10: order lifecycle ----
            'Order',       // -> Tenant, User, Currency
            // Wallet FK order_wallet_payments.order_id -> orders (DATA-001);
            // must run after Order. Core wallet_* tables only need Tenant/User/Currency.
            'Wallet',            // -> Tenant, User, Currency, Order
            'OrderReturn', // -> Tenant

            // ---- Layer 11: post-order / fulfillment ----
            'Payment',          // -> Tenant, Currency
            'Refund',           // -> Tenant, Currency
            'Invoice',          // -> Tenant, Currency, Order, Payment (event), Refund (credit notes)
            'SettlementPayout', // -> Tenant, Currency
            'ShippingProvider', // -> Tenant, Currency
            'GiftCard',         // -> Tenant, Currency
            'PriceList',        // -> Tenant, Currency
            'SupportTicket',    // -> Tenant, User, Order, Notification
            'Webhook',          // -> Tenant

            // ---- Layer 12: analytics & aggregates ----
            'Reports',       // commerce_report_snapshots
            'Dashboard',            // no migrations
            'AuditLog',             // no FK deps beyond base
            'RecommendationEngine', // no migrations

            // ---- Layer 13: platform billing and operational orchestration ----
            'Subscription', // versioned plans, billing, merchant provisioning
            'MarketplaceOps', // consumes order/vendor evidence without reversing producer dependencies
        ],

        /*
        |--------------------------------------------------------------------------
        | Modules assets path
        |--------------------------------------------------------------------------
        |
        | Here you may update the modules' assets path.
        |
        */
        'assets' => public_path('modules'),

        /*
        |--------------------------------------------------------------------------
        | The migrations' path
        |--------------------------------------------------------------------------
        |
        | Where you run the 'module:publish-migration' command, where do you publish the
        | the migration files?
        |
        */
        'migration' => base_path('database/migrations'),

        /*
        |--------------------------------------------------------------------------
        | The app path
        |--------------------------------------------------------------------------
        |
        | app folder name
        | for example can change it to 'src' or 'App'
        */
        'app_folder' => 'App/',

        /*
        |--------------------------------------------------------------------------
        | Generator path
        |--------------------------------------------------------------------------
        | Customise the paths where the folders will be generated.
        | Setting the generate key to false will not generate that folder
        */
        'generator' => [
            // app/
            'actions' => ['path' => 'App/Actions', 'generate' => false],
            'casts' => ['path' => 'App/Casts', 'generate' => false],
            'channels' => ['path' => 'App/Broadcasting', 'generate' => false],
            'class' => ['path' => 'App/Classes', 'generate' => false],
            'command' => ['path' => 'App/Console', 'generate' => false],
            'component-class' => ['path' => 'App/View/Components', 'generate' => false],
            'emails' => ['path' => 'App/Emails', 'generate' => false],
            'event' => ['path' => 'App/Events', 'generate' => false],
            'enums' => ['path' => 'App/Enums', 'generate' => false],
            'exceptions' => ['path' => 'App/Exceptions', 'generate' => false],
            'jobs' => ['path' => 'App/Jobs', 'generate' => false],
            'helpers' => ['path' => 'App/Helpers', 'generate' => false],
            'interfaces' => ['path' => 'App/Interfaces', 'generate' => false],
            'listener' => ['path' => 'App/Listeners', 'generate' => false],
            'model' => ['path' => 'App/Models', 'generate' => false],
            'notifications' => ['path' => 'App/Notifications', 'generate' => false],
            'observer' => ['path' => 'App/Observers', 'generate' => false],
            'policies' => ['path' => 'App/Policies', 'generate' => false],
            'provider' => ['path' => 'App/Providers', 'generate' => true],
            'repository' => ['path' => 'App/Repositories', 'generate' => false],
            'resource' => ['path' => 'App/Transformers', 'generate' => false],
            'route-provider' => ['path' => 'App/Providers', 'generate' => true],
            'rules' => ['path' => 'App/Rules', 'generate' => false],
            'services' => ['path' => 'App/Services', 'generate' => false],
            'scopes' => ['path' => 'App/Models/Scopes', 'generate' => false],
            'traits' => ['path' => 'App/Traits', 'generate' => false],

            // app/Http/
            'controller' => ['path' => 'App/Http/Controllers', 'generate' => true],
            'filter' => ['path' => 'App/Http/Middleware', 'generate' => false],
            'request' => ['path' => 'App/Http/Requests', 'generate' => false],

            // config/
            'config' => ['path' => 'config', 'generate' => true],

            // database/
            'factory' => ['path' => 'database/factories', 'generate' => true],
            'migration' => ['path' => 'Database/migrations', 'generate' => true],
            'seeder' => ['path' => 'database/seeders', 'generate' => true],

            // lang/
            'lang' => ['path' => 'lang', 'generate' => false],

            // resource/
            'assets' => ['path' => 'resources/assets', 'generate' => true],
            'component-view' => ['path' => 'resources/views/components', 'generate' => false],
            'views' => ['path' => 'resources/views', 'generate' => true],

            // routes/
            'routes' => ['path' => 'routes', 'generate' => true],

            // tests/
            'test-feature' => ['path' => 'tests/Feature', 'generate' => true],
            'test-unit' => ['path' => 'tests/Unit', 'generate' => true],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Auto Discover of Modules
    |--------------------------------------------------------------------------
    |
    | Here you configure auto discover of module
    | This is useful for simplify module providers.
    |
    */
    'auto-discover' => [
        /*
        |--------------------------------------------------------------------------
        | Migrations
        |--------------------------------------------------------------------------
        |
        | This option for register migration automatically.
        |
        */
        'migrations' => false,

        /*
        |--------------------------------------------------------------------------
        | Translations
        |--------------------------------------------------------------------------
        |
        | This option for register lang file automatically.
        |
        */
        'translations' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Package commands
    |--------------------------------------------------------------------------
    |
    | Here you can define which commands will be visible and used in your
    | application. You can add your own commands to merge section.
    |
    */
    'commands' => ConsoleServiceProvider::defaultCommands()
        ->merge([
            // New commands go here
        ])->toArray(),

    /*
    |--------------------------------------------------------------------------
    | Scan Path
    |--------------------------------------------------------------------------
    |
    | Here you define which folder will be scanned. By default will scan vendor
    | directory. This is useful if you host the package in packagist website.
    |
    */
    'scan' => [
        'enabled' => false,
        'paths' => [
            base_path('vendor/*/*'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Composer File Template
    |--------------------------------------------------------------------------
    |
    | Here is the config for the composer.json file, generated by this package
    |
    */
    'composer' => [
        'vendor' => env('MODULE_VENDOR', 'nwidart'),
        'author' => [
            'name' => env('MODULE_AUTHOR_NAME', 'Nicolas Widart'),
            'email' => env('MODULE_AUTHOR_EMAIL', 'n.widart@gmail.com'),
        ],
        'composer-output' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Choose what laravel-modules will register as custom namespaces.
    | Setting one to false will require you to register that part
    | in your own Service Provider class.
    |--------------------------------------------------------------------------
    */
    'register' => [
        'translations' => true,
        /**
         * load files on boot or register method
         */
        'files' => 'register',
    ],

    /*
    |--------------------------------------------------------------------------
    | Activators
    |--------------------------------------------------------------------------
    |
    | You can define new types of activators here, file, database, etc. The only
    | required parameter is 'class'.
    | The file activator will store the activation status in storage/installed_modules
    */
    'activators' => [
        'file' => [
            'class' => FileActivator::class,
            'statuses-file' => base_path('modules_statuses.json'),
        ],
    ],

    'activator' => 'file',
];
