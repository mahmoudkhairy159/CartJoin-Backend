# Promotion

## Rule changes

Update, activation and deletion acquire a store-specific lock on the promotion. Replacing nested rules or rewards takes place inside the same transaction. If a child insert fails, the original rows remain in place. [Controller tests](Tests/Feature/PromotionControllerTest.php) cover the rejected reward path.
