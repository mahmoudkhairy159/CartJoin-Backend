import type { Plugin } from "@opencode-ai/plugin"

export const SessionNotificationPlugin: Plugin = async ({ $ }) => {
  return {
    event: async ({ event }) => {
      if (event.type === "session.idle") {
        try {
          await $`powershell -Command "[System.Reflection.Assembly]::LoadWithPartialName('System.Windows.Forms'); [System.Windows.Forms.MessageBox]::Show('OpenCode session completed!', 'OpenCode', 'OK', 'Information')" 2>$null`
        } catch {
          // non-blocking
        }
      }
    },
  }
}
