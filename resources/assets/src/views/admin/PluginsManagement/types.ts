export type Plugin = {
  name: string
  title: string
  description: string
  version: string
  enabled: boolean
  config: boolean
  readme: boolean
  vendor: string[]
  conflicts: Record<string, string>
  provides: string[]
  replaces: string[]
  icon: { fa: string; faType: 'fas' | 'fab'; bg: string }
}
