import { useState, useEffect } from 'react'

export default function useBlessingExtra<T>(key: string, defaultValue?: T): T {
  const [value, setValue] = useState<T>(defaultValue!)

  useEffect(() => {
    // 页面没注入这个 key 时要退回默认值，否则调用方拿到 undefined，
    // 像 `defaultValue` 是对象的地方一取属性就炸。
    setValue((blessing.extra[key] ?? defaultValue) as T)
  }, [key])

  return value
}
