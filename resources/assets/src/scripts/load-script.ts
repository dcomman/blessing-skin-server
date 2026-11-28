const loaded = new Map<string, Promise<void>>()

/**
 * Load an external script once and reuse the same promise for later calls.
 */
export default function loadScript(src: string): Promise<void> {
  if (!loaded.has(src)) {
    loaded.set(
      src,
      new Promise<void>((resolve, reject) => {
        const script = document.createElement('script')
        script.src = src
        script.async = true
        script.onload = () => resolve()
        script.onerror = () => {
          loaded.delete(src)
          reject(new Error(`Failed to load script: ${src}`))
        }
        document.head.appendChild(script)
      }),
    )
  }
  return loaded.get(src)!
}
