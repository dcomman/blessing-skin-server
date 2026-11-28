export type App = {
  id: number | string
  name: string
  // Only returned once, right after the client is created.
  secret: string | null
  redirect: string
}
