import type { Plugin } from "@opencode-ai/plugin"

export const LaravelFormatterPlugin: Plugin = async ({ $ }) => {
  return {
    "file.edited": async (input) => {
      if (input.file.endsWith(".php")) {
        try {
          await $`./vendor/bin/pint ${input.file} --quiet`
        } catch {
          // pint may fail if file has syntax errors — that's ok
        }
      }
    },
  }
}
