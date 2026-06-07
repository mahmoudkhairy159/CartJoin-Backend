# Notification Flow

```mermaid
sequenceDiagram
  participant Actor
  participant NotificationController
  participant NotificationService
  participant FCM
  participant DB
  Actor->>NotificationController: create/list/mark/read/subscribe
  NotificationController->>NotificationService: target audience or topic
  NotificationService->>DB: notifications, topics, subscriptions, tokens
  NotificationService->>FCM: send push notification when configured
```

Notification services target audiences by actor type, tenant, topics, subscriptions, and FCM tokens.