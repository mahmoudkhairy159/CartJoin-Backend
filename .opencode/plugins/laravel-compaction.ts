import type { Plugin } from "@opencode-ai/plugin"

export const CompactionPlugin: Plugin = async (ctx) => {
  return {
    "experimental.session.compacting": async (input, output) => {
      output.context.push(`## Laravel Modular Monolith Context
- This is a Laravel 12 modular monolith with 14 domain modules under Modules/
- 4-layer pattern: Controller → Service → Repository → Model
- 4 API guards: admin-api, api, driver-api, tenant-api
- JWT auth (php-open-source-saver/jwt-auth), Octane + Swoole runtime
- Never use response()->json() — use ApiResponseTrait methods
- Never use SoftDeletes — use deleted_by_user_at timestamp
- Run ./vendor/bin/pint after PHP changes
- Run composer test or php artisan test --compact for testing`)
    },
  }
}
