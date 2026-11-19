# Tenant Ownership Inventory

**Captured:** 2026-08-10  
**Source:** `php artisan tenancy:audit-scoping --json`

This is the complete live model inventory used for Feature 077 classification. `T?` entries require explicit access handling; `P→T / PIVOT` entries inherit ownership from a parent or relationship and intentionally do not receive the automatic trait. Repository predicate detection is static evidence and is retained as defence in depth.

The later `commission_capture_failures` table is tenant-owned finance repair work (`T-FIN`) with a required tenant foreign key and no Eloquent model. Commission performs scoped item reads and writes through `OrderItemCommissionRepository`. The existing central repair job selects a bounded batch across tenants and uses each row's retained tenant and order identity for further reads and writes.

Payment and Refund reconciliation case event tables are tenant-owned finance history (`T-FIN`). `CaseRepository` writes and reads each history using both the tenant ID and case ID.

| Model | Table | Class | Nullable | Scope | Repository predicate |
|---|---|---:|---:|---:|---:|
| `Modules/Admin/App/Models/Admin` | `admins` | G / P→T | no | no | no |
| `Modules/Admin/App/Models/AdminOTP` | `admin_o_t_ps` | G / P→T | no | no | no |
| `Modules/Admin/App/Models/Role` | `roles` | G / P→T | no | no | no |
| `Modules/Admin/App/Models/RoleTranslation` | `role_translations` | G / P→T | no | no | no |
| `Modules/Area/App/Models/City` | `cities` | G / P→T | no | no | no |
| `Modules/Area/App/Models/CityTranslation` | `city_translations` | G / P→T | no | no | no |
| `Modules/Area/App/Models/Country` | `countries` | G / P→T | no | no | no |
| `Modules/Area/App/Models/CountryTranslation` | `country_translations` | G / P→T | no | no | no |
| `Modules/Area/App/Models/State` | `states` | G / P→T | no | no | no |
| `Modules/Area/App/Models/StateTranslation` | `state_translations` | G / P→T | no | no | no |
| `Modules/AuditLog/App/Models/AuditLog` | `audit_logs` | T? | yes | no | yes |
| `Modules/Banner/App/Models/Banner` | `banners` | T | no | yes | yes |
| `Modules/Banner/App/Models/BannerTranslation` | `banner_translations` | P→T / PIVOT | no | no | no |
| `Modules/Brand/App/Models/Brand` | `brands` | T | no | yes | no |
| `Modules/Brand/App/Models/BrandTranslation` | `brand_translations` | P→T / PIVOT | no | no | no |
| `Modules/Cart/App/Models/Cart` | `carts` | T | no | yes | no |
| `Modules/Cart/App/Models/CartItem` | `cart_items` | T | no | yes | no |
| `Modules/Category/App/Models/Category` | `categories` | T | no | yes | yes |
| `Modules/Category/App/Models/CategoryTranslation` | `category_translations` | P→T / PIVOT | no | no | no |
| `Modules/Cms/App/Models/CmsPage` | `cms_pages` | T | no | yes | yes |
| `Modules/Cms/App/Models/CmsPageMedia` | `cms_page_media` | P→T / PIVOT | no | no | no |
| `Modules/Cms/App/Models/CmsPageTranslation` | `cms_page_translations` | P→T / PIVOT | no | no | no |
| `Modules/Cms/App/Models/ContentBlock` | `content_blocks` | T | no | yes | yes |
| `Modules/Cms/App/Models/ContentBlockTranslation` | `content_block_translations` | P→T / PIVOT | no | no | no |
| `Modules/Cms/App/Models/NavigationMenu` | `navigation_menus` | T | no | yes | yes |
| `Modules/Cms/App/Models/NavigationMenuItem` | `navigation_menu_items` | P→T / PIVOT | no | no | no |
| `Modules/Cms/App/Models/NavigationMenuTranslation` | `navigation_menu_translations` | P→T / PIVOT | no | no | no |
| `Modules/Commission/App/Models/CommissionAdjustment` | `commission_adjustments` | T-FIN | no | yes | yes |
| `Modules/Commission/App/Models/CommissionRule` | `commission_rules` | T-FIN | no | yes | yes |
| `Modules/Commission/App/Models/OrderItemCommission` | `order_item_commissions` | T-FIN | no | yes | yes |
| `Modules/Core/App/Models/Color` | `colors` | T? | no | no | no |
| `Modules/Core/App/Models/ColorTranslation` | `color_translations` | T? | no | no | no |
| `Modules/Core/App/Models/CoreConfig` | `core_configs` | T? | no | no | no |
| `Modules/Core/App/Models/Tag` | `tags` | T? | no | no | no |
| `Modules/Core/App/Models/WorkingHour` | `working_hours` | T? | no | no | no |
| `Modules/Core/App/Models/WorkingHourSlot` | `working_hour_slots` | T? | no | no | no |
| `Modules/Coupon/App/Models/Coupon` | `coupons` | T | no | yes | yes |
| `Modules/Coupon/App/Models/CouponCategory` | `coupon_categories` | P→T / PIVOT | no | no | no |
| `Modules/Coupon/App/Models/CouponProduct` | `coupon_products` | P→T / PIVOT | no | no | no |
| `Modules/Coupon/App/Models/CouponRedemption` | `coupon_redemptions` | T | no | yes | no |
| `Modules/Coupon/App/Models/CouponTranslation` | `coupon_translations` | P→T / PIVOT | no | no | no |
| `Modules/Currency/App/Models/Currency` | `currencies` | G / P→T | no | no | no |
| `Modules/Currency/App/Models/CurrencyTranslation` | `currency_translations` | G / P→T | no | no | no |
| `Modules/Dashboard/App/Models/DashboardWidgetSnapshot` | `dashboard_widget_snapshots` | T? | yes | no | no |
| `Modules/Faqs/App/Models/Faq` | `faqs` | T | no | yes | yes |
| `Modules/Faqs/App/Models/FaqCategory` | `faq_categories` | T | no | yes | yes |
| `Modules/Faqs/App/Models/FaqCategoryTranslation` | `faq_category_translations` | P→T / PIVOT | no | no | no |
| `Modules/Faqs/App/Models/FaqTranslation` | `faq_translations` | P→T / PIVOT | no | no | no |
| `Modules/FlashSale/App/Models/FlashSale` | `flash_sales` | T | no | yes | no |
| `Modules/FlashSale/App/Models/FlashSaleProduct` | `flash_sale_products` | T | no | yes | no |
| `Modules/FlashSale/App/Models/FlashSaleTranslation` | `flash_sale_translations` | P→T / PIVOT | no | no | no |
| `Modules/GiftCard/App/Models/CartGiftCardApplication` | `cart_gift_card_applications` | T-FIN | no | yes | no |
| `Modules/GiftCard/App/Models/GiftCard` | `gift_cards` | T-FIN | no | yes | no |
| `Modules/GiftCard/App/Models/GiftCardPolicy` | `gift_card_policies` | T-FIN | no | yes | no |
| `Modules/GiftCard/App/Models/GiftCardReservation` | `gift_card_reservations` | T-FIN | no | yes | no |
| `Modules/GiftCard/App/Models/GiftCardTransaction` | `gift_card_transactions` | T-FIN | no | yes | no |
| `Modules/GiftCard/App/Models/OrderGiftCardRedemption` | `order_gift_card_redemptions` | T-FIN | no | yes | no |
| `Modules/Inventory/App/Models/InventoryAdjustment` | `inventory_adjustments` | T | no | yes | no |
| `Modules/Inventory/App/Models/InventoryAdjustmentItem` | `inventory_adjustment_items` | P→T / PIVOT | no | no | no |
| `Modules/Inventory/App/Models/InventoryBalance` | `inventory_balances` | T | no | yes | no |
| `Modules/Inventory/App/Models/InventoryLocation` | `inventory_locations` | T | no | yes | no |
| `Modules/Inventory/App/Models/InventoryLocationTranslation` | `inventory_location_translations` | P→T / PIVOT | no | no | no |
| `Modules/Inventory/App/Models/InventoryMovement` | `inventory_movements` | T | no | yes | no |
| `Modules/Inventory/App/Models/InventoryReservation` | `inventory_reservations` | T | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyAccount` | `loyalty_accounts` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyAdjustmentRequest` | `loyalty_adjustment_requests` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyAuditEvent` | `loyalty_audit_events` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyExport` | `loyalty_exports` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyNotificationDelivery` | `loyalty_notification_deliveries` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyPointLot` | `loyalty_point_lots` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyProgram` | `loyalty_programs` | T-FIN | no | yes | yes |
| `Modules/Loyalty/App/Models/LoyaltyProgramTranslation` | `loyalty_program_translations` | P→T / PIVOT | no | no | no |
| `Modules/Loyalty/App/Models/LoyaltyProgramVersion` | `loyalty_program_versions` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyRedemptionReservation` | `loyalty_redemption_reservations` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyReservationAllocation` | `loyalty_reservation_allocations` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyRiskAlert` | `loyalty_risk_alerts` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyTier` | `loyalty_tiers` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyTierHistory` | `loyalty_tier_histories` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/LoyaltyTierTranslation` | `loyalty_tier_translations` | P→T / PIVOT | no | no | no |
| `Modules/Loyalty/App/Models/LoyaltyTransaction` | `loyalty_transactions` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/OrderLoyaltyRedemption` | `order_loyalty_redemptions` | T-FIN | no | yes | no |
| `Modules/Loyalty/App/Models/OrderLoyaltyRedemptionAllocation` | `order_loyalty_redemption_allocations` | T-FIN | no | yes | no |
| `Modules/Notification/App/Models/AdminFcmToken` | `admin_fcm_tokens` | G / P→T | no | no | no |
| `Modules/Notification/App/Models/Notification` | `system_notifications` | G / P→T | no | no | no |
| `Modules/Notification/App/Models/NotificationSubscription` | `notification_subscriptions` | G / P→T | no | no | no |
| `Modules/Notification/App/Models/NotificationTopic` | `notification_topics` | G / P→T | no | no | no |
| `Modules/Notification/App/Models/NotificationTranslation` | `system_notification_translations` | G / P→T | no | no | no |
| `Modules/Notification/App/Models/NotificationUser` | `system_notification_users` | G / P→T | no | no | no |
| `Modules/Order/App/Models/Order` | `orders` | T-FIN | no | yes | no |
| `Modules/Order/App/Models/OrderAddress` | `order_addresses` | T-FIN | no | yes | no |
| `Modules/Order/App/Models/OrderItem` | `order_items` | T-FIN | no | yes | yes |
| `Modules/Order/App/Models/OrderNote` | `order_notes` | T-FIN | no | yes | no |
| `Modules/Order/App/Models/OrderStatusHistory` | `order_status_history` | T-FIN | no | yes | no |
| `Modules/OrderReturn/App/Models/ReturnItem` | `return_items` | P→T / PIVOT | no | no | no |
| `Modules/OrderReturn/App/Models/ReturnRequest` | `return_requests` | T | no | yes | yes |
| `Modules/OrderReturn/App/Models/ReturnShipment` | `return_shipments` | P→T / PIVOT | no | no | no |
| `Modules/OrderReturn/App/Models/ReturnStatusHistory` | `return_status_history` | T | no | yes | no |
| `Modules/Payment/App/Models/Payment` | `payments` | T-FIN | no | yes | yes |
| `Modules/Payment/App/Models/PaymentEvent` | `payment_events` | T? | yes | no | no |
| `Modules/Payment/App/Models/PaymentGateway` | `payment_gateways` | T-FIN | no | yes | yes |
| `Modules/Payment/App/Models/PaymentIntent` | `payment_intents` | T-FIN | no | yes | no |
| `Modules/Payment/App/Models/PaymentReconciliationCase` | `payment_reconciliation_cases` | T-FIN | no | yes | yes |
| `Modules/PriceList/App/Models/PriceList` | `price_lists` | T | no | yes | no |
| `Modules/PriceList/App/Models/PriceListItem` | `price_list_items` | P→T / PIVOT | no | no | no |
| `Modules/PriceList/App/Models/UserGroup` | `user_groups` | T | no | yes | no |
| `Modules/Pricing/App/Models/ProductPrice` | `product_prices` | T | no | yes | no |
| `Modules/Product/App/Models/Attribute` | `attributes` | T | no | yes | no |
| `Modules/Product/App/Models/AttributeGroup` | `attribute_groups` | T | no | yes | no |
| `Modules/Product/App/Models/AttributeGroupTranslation` | `attribute_group_translations` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/AttributeTranslation` | `attribute_translations` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/AttributeValue` | `attribute_values` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/AttributeValueTranslation` | `attribute_value_translations` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/Product` | `products` | T | no | yes | yes |
| `Modules/Product/App/Models/ProductImage` | `product_images` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/ProductTranslation` | `product_translations` | P→T / PIVOT | no | no | no |
| `Modules/Product/App/Models/ProductVariant` | `product_variants` | T | no | yes | yes |
| `Modules/Product/App/Models/ProductVariantTranslation` | `product_variant_translations` | P→T / PIVOT | no | no | no |
| `Modules/Promotion/App/Models/Promotion` | `promotions` | T | no | yes | yes |
| `Modules/Promotion/App/Models/PromotionRedemption` | `promotion_redemptions` | T | no | yes | no |
| `Modules/Promotion/App/Models/PromotionReward` | `promotion_rewards` | T | no | yes | no |
| `Modules/Promotion/App/Models/PromotionRule` | `promotion_rules` | T | no | yes | no |
| `Modules/RecommendationEngine/App/Models/ProductRelation` | `product_relations` | T | no | yes | no |
| `Modules/RecommendationEngine/App/Models/RecommendationExclusion` | `recommendation_exclusions` | T | no | yes | no |
| `Modules/RecommendationEngine/App/Models/RecommendationMetric` | `recommendation_metrics` | T | no | yes | no |
| `Modules/RecommendationEngine/App/Models/RecommendationRanking` | `recommendation_rankings` | T | no | yes | no |
| `Modules/Refund/App/Models/Refund` | `refunds` | T-FIN | no | yes | yes |
| `Modules/Refund/App/Models/RefundEvent` | `refund_events` | T-FIN | no | yes | no |
| `Modules/Refund/App/Models/RefundReconciliationCase` | `refund_reconciliation_cases` | T-FIN | no | yes | yes |
| `Modules/Refund/App/Models/RefundItem` | `refund_items` | P→T / PIVOT | no | no | no |
| `Modules/Refund/App/Models/RefundStatusHistory` | `refund_status_history` | T-FIN | no | yes | no |
| `Modules/Reports/App/Models/CommerceReportSnapshot` | `commerce_report_snapshots` | T? | yes | no | yes |
| `Modules/Review/App/Models/ProductAnswer` | `product_answers` | P→T / PIVOT | no | no | no |
| `Modules/Review/App/Models/ProductQuestion` | `product_questions` | T | no | yes | yes |
| `Modules/Review/App/Models/ProductRatingSummary` | `product_rating_summaries` | T | no | yes | yes |
| `Modules/Review/App/Models/Review` | `reviews` | T | no | yes | yes |
| `Modules/Review/App/Models/ReviewImage` | `review_images` | P→T / PIVOT | no | no | no |
| `Modules/Review/App/Models/ReviewResponse` | `review_responses` | T | no | yes | no |
| `Modules/Review/App/Models/ReviewVote` | `review_votes` | P→T / PIVOT | no | no | no |
| `Modules/Search/App/Models/SearchQueryLog` | `search_query_logs` | T | no | yes | no |
| `Modules/Seo/App/Models/SeoMetaOverride` | `seo_meta_overrides` | T | no | yes | yes |
| `Modules/Seo/App/Models/SeoRedirect` | `seo_redirects` | T | no | yes | yes |
| `Modules/Settings/App/Models/FeatureFlag` | `feature_flags` | T? | yes | no | yes |
| `Modules/Settings/App/Models/PlatformSetting` | `platform_settings` | T? | no | no | no |
| `Modules/SettlementPayout/App/Models/Payout` | `payouts` | T-FIN | no | yes | yes |
| `Modules/SettlementPayout/App/Models/PayoutEvent` | `payout_events` | T-FIN | no | yes | yes |
| `Modules/SettlementPayout/App/Models/Settlement` | `settlements` | T-FIN | no | yes | yes |
| `Modules/SettlementPayout/App/Models/SettlementLine` | `settlement_lines` | T-FIN | no | yes | yes |
| `Modules/SettlementPayout/App/Models/TenantVendorSettlementSetting` | `tenant_vendor_settlement_settings` | T-FIN | no | yes | yes |
| `Modules/Shipping/App/Models/Shipment` | `shipments` | T | no | yes | yes |
| `Modules/Shipping/App/Models/ShipmentEvent` | `shipment_events` | T | no | yes | no |
| `Modules/Shipping/App/Models/ShippingMethod` | `shipping_methods` | T | no | yes | yes |
| `Modules/Shipping/App/Models/ShippingMethodTranslation` | `shipping_method_translations` | P→T / PIVOT | no | no | no |
| `Modules/Shipping/App/Models/ShippingRate` | `shipping_rates` | T | no | yes | yes |
| `Modules/Shipping/App/Models/ShippingZone` | `shipping_zones` | T | no | yes | yes |
| `Modules/Shipping/App/Models/ShippingZoneRegion` | `shipping_zone_regions` | P→T / PIVOT | no | no | no |
| `Modules/Shipping/App/Models/ShippingZoneTranslation` | `shipping_zone_translations` | P→T / PIVOT | no | no | no |
| `Modules/ShippingProvider/App/Models/ProviderRateQuote` | `provider_rate_quotes` | T | no | yes | no |
| `Modules/ShippingProvider/App/Models/ShipmentLabel` | `shipment_labels` | T | no | yes | yes |
| `Modules/ShippingProvider/App/Models/ShippingProvider` | `shipping_providers` | P→T / PIVOT | no | no | no |
| `Modules/ShippingProvider/App/Models/TenantShippingProvider` | `tenant_shipping_providers` | T | no | yes | no |
| `Modules/Storefront/App/Models/StorefrontSettings` | `storefront_settings` | T | no | yes | yes |
| `Modules/SupportTicket/App/Models/SupportTicket` | `support_tickets` | T? | yes | no | no |
| `Modules/SupportTicket/App/Models/SupportTicketAttachment` | `support_ticket_attachments` | T? | yes | no | no |
| `Modules/SupportTicket/App/Models/SupportTicketLink` | `support_ticket_links` | T? | yes | no | no |
| `Modules/SupportTicket/App/Models/SupportTicketMessage` | `support_ticket_messages` | T? | yes | no | no |
| `Modules/Tax/App/Models/Tax` | `taxes` | T | no | yes | no |
| `Modules/Tax/App/Models/TaxTranslation` | `tax_translations` | P→T / PIVOT | no | no | no |
| `Modules/Tenant/App/Models/BranchAddress` | `branch_addresses` | T | no | yes | no |
| `Modules/Tenant/App/Models/BranchVendorAccess` | `branch_vendor_access` | P→T / PIVOT | no | no | no |
| `Modules/Tenant/App/Models/Tenant` | `tenants` | ROOT | no | no | no |
| `Modules/Tenant/App/Models/TenantBranch` | `tenant_branches` | T | no | yes | yes |
| `Modules/Tenant/App/Models/TenantBranchTranslation` | `tenant_branch_translations` | P→T / PIVOT | no | no | no |
| `Modules/Tenant/App/Models/TenantSetting` | `tenant_settings` | T | no | yes | no |
| `Modules/Tenant/App/Models/TenantTranslation` | `tenant_translations` | P→T / PIVOT | no | no | no |
| `Modules/TenantAdmin/App/Models/TenantAdmin` | `tenant_admins` | T | no | yes | yes |
| `Modules/TenantAdmin/App/Models/TenantAdminAddress` | `tenant_admin_addresses` | T | no | yes | no |
| `Modules/TenantAdmin/App/Models/TenantAdminFcmToken` | `tenant_admin_fcm_tokens` | T? | no | no | no |
| `Modules/TenantAdmin/App/Models/TenantAdminProfile` | `tenant_admin_profiles` | T? | no | no | no |
| `Modules/TenantAdmin/App/Models/TenantOTP` | `tenant_admin_o_t_ps` | T? | no | no | no |
| `Modules/TenantAdmin/App/Models/TenantRole` | `tenant_roles` | T | no | yes | no |
| `Modules/TenantAdmin/App/Models/TenantRoleTranslation` | `tenant_role_translations` | P→T / PIVOT | no | no | no |
| `Modules/User/App/Models/FcmToken` | `fcm_tokens` | P→T / PIVOT | no | no | no |
| `Modules/User/App/Models/OTP` | `o_t_ps` | P→T / PIVOT | no | no | no |
| `Modules/User/App/Models/User` | `users` | T | no | yes | yes |
| `Modules/User/App/Models/UserAddress` | `user_addresses` | T | no | yes | no |
| `Modules/User/App/Models/UserAuthProvider` | `user_auth_providers` | P→T / PIVOT | no | no | no |
| `Modules/Vendor/App/Models/TenantVendor` | `tenant_vendors` | T? | no | no | yes |
| `Modules/Vendor/App/Models/Vendor` | `vendors` | T? | no | no | no |
| `Modules/Vendor/App/Models/VendorAddress` | `vendor_addresses` | T? | yes | no | yes |
| `Modules/Vendor/App/Models/VendorDocument` | `vendor_documents` | T? | no | no | no |
| `Modules/Vendor/App/Models/VendorPayoutAccount` | `vendor_payout_accounts` | T? | no | no | yes |
| `Modules/Vendor/App/Models/VendorTranslation` | `vendor_translations` | T? | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdmin` | `vendor_admins` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdminAddress` | `vendor_admin_addresses` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdminFcmToken` | `vendor_admin_fcm_tokens` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdminInvite` | `vendor_admin_invites` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdminOtp` | `vendor_admin_otps` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorAdminProfile` | `vendor_admin_profiles` | G / P→T | no | no | no |
| `Modules/VendorAdmin/App/Models/VendorRole` | `vendor_roles` | G / P→T | no | no | no |
| `Modules/Wallet/App/Models/OrderWalletPayment` | `order_wallet_payments` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/OrderWalletPaymentAllocation` | `order_wallet_payment_allocations` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletAccount` | `wallet_accounts` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletAdjustmentRequest` | `wallet_adjustment_requests` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletAuditEvent` | `wallet_audit_events` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletExport` | `wallet_exports` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletHold` | `wallet_holds` | T-FIN | no | yes | no |
| `Modules/Wallet/App/Models/WalletLedgerEntry` | `wallet_ledger_entries` | T-FIN | no | yes | yes |
| `Modules/Wallet/App/Models/WalletReconciliationCase` | `wallet_reconciliation_cases` | T-FIN | no | yes | no |
| `Modules/Webhook/App/Models/TenantWebhook` | `tenant_webhooks` | T | no | yes | yes |
| `Modules/Webhook/App/Models/TenantWebhookDelivery` | `tenant_webhook_deliveries` | T | no | yes | yes |
| `Modules/Webhook/App/Models/TenantWebhookDeliveryAttempt` | `tenant_webhook_delivery_attempts` | P→T / PIVOT | no | no | yes |
| `Modules/Wishlist/App/Models/Wishlist` | `wishlists` | T | no | yes | no |
| `Modules/Wishlist/App/Models/WishlistItem` | `wishlist_items` | T | no | yes | no |
