import React from 'react'
import { act, render, fireEvent, waitFor } from '@testing-library/react'
import Reaptcha from 'reaptcha'
import { t } from '@/scripts/i18n'
import Captcha from '@/components/Captcha'

jest.mock('@/scripts/load-script')

// eslint-disable-next-line import/first
import loadScript from '@/scripts/load-script'

const mockLoadScript = loadScript as jest.Mock

describe('picture captcha', () => {
  it('retrieve value', async () => {
    const ref = React.createRef<Captcha>()
    const { getByPlaceholderText } = render(<Captcha ref={ref} />)

    fireEvent.input(getByPlaceholderText(t('auth.captcha')), {
      target: { value: 'abc' },
    })
    expect(await ref.current?.execute()).toBe('abc')
  })

  it('refresh on click', async () => {
    const spy = jest.spyOn(Date, 'now')

    const ref = React.createRef<Captcha>()
    const { getByAltText } = render(<Captcha ref={ref} />)

    fireEvent.click(getByAltText(t('auth.captcha')))
    expect(spy).toBeCalled()
  })

  it('refresh programatically', async () => {
    const spy = jest.spyOn(Date, 'now')

    const ref = React.createRef<Captcha>()
    render(<Captcha ref={ref} />)

    ref.current?.reset()
    expect(spy).toBeCalled()
  })
})

describe('recaptcha', () => {
  beforeEach(() => {
    window.blessing.extra = {
      captcha_provider: 'recaptcha',
      recaptcha: 'sitekey',
      invisible: false,
    }
  })

  it('retrieve value', async () => {
    window.blessing.extra.invisible = true
    const spy = jest.spyOn(Reaptcha.prototype, 'execute')

    const ref = React.createRef<Captcha>()
    render(<Captcha ref={ref} />)

    const value = await ref.current?.execute()
    expect(spy).toBeCalled()
    expect(value).toBe('token')
  })

  it('refresh programatically', async () => {
    const spy = jest.spyOn(Reaptcha.prototype, 'reset')

    const ref = React.createRef<Captcha>()
    render(<Captcha ref={ref} />)

    ref.current?.reset()
    expect(spy).toBeCalled()
  })
})

describe('tencent captcha', () => {
  let challengeCallback: (res: Record<string, unknown>) => void

  beforeEach(() => {
    window.blessing.extra = { captcha_provider: 'tcaptcha', tcaptcha: 'appid' }
    mockLoadScript.mockResolvedValue(undefined)
    class TencentCaptcha {
      show = jest.fn()

      constructor(
        _appId: string,
        callback: (res: Record<string, unknown>) => void,
      ) {
        challengeCallback = callback
      }
    }
    ;(window as any).TencentCaptcha = TencentCaptcha
  })

  it('retrieve value after challenge', async () => {
    const ref = React.createRef<Captcha>()
    const { getByText } = render(<Captcha ref={ref} />)
    expect(getByText(t('auth.captcha-verify-button'))).toBeInTheDocument()

    let promise: Promise<string> | undefined
    await act(async () => {
      promise = ref.current?.execute()
      expect(mockLoadScript).toBeCalledWith(
        'https://turing.captcha.qcloud.com/TCaptcha.js',
      )
      await waitFor(() => expect(challengeCallback).toBeDefined())
      challengeCallback({ ret: 0, ticket: 't01', randstr: 'r01' })
      await expect(promise).resolves.toBe(
        JSON.stringify({ ticket: 't01', randstr: 'r01' }),
      )
    })
    expect(getByText(t('auth.captcha-verified'))).toBeInTheDocument()
  })

  it('reset clears the token', async () => {
    const ref = React.createRef<Captcha>()
    const { getByText } = render(<Captcha ref={ref} />)

    let promise: Promise<string> | undefined
    await act(async () => {
      promise = ref.current?.execute()
      await waitFor(() => expect(challengeCallback).toBeDefined())
      challengeCallback({ ret: 0, ticket: 't01', randstr: 'r01' })
      await promise
    })

    act(() => ref.current?.reset())
    expect(getByText(t('auth.captcha-verify-button'))).toBeInTheDocument()
  })

  it('open the challenge by clicking the button', () => {
    const ref = React.createRef<Captcha>()
    const { getByText } = render(<Captcha ref={ref} />)

    fireEvent.click(getByText(t('auth.captcha-verify-button')))
    expect(mockLoadScript).toBeCalled()
  })
})

describe('netease yidun captcha', () => {
  let config: {
    captchaId: string
    mode: string
    onVerify: (err: unknown, data: { validate: string }) => void
  }
  let onReady: (instance: { popUp: () => void }) => void

  beforeEach(() => {
    window.blessing.extra = { captcha_provider: 'necaptcha', necaptcha: 'cid' }
    mockLoadScript.mockResolvedValue(undefined)
    ;(window as any).initNECaptcha = jest.fn((cfg, ready) => {
      config = cfg
      onReady = ready
    })
  })

  it('retrieve value after challenge', async () => {
    const ref = React.createRef<Captcha>()
    const { getByText } = render(<Captcha ref={ref} />)
    expect(getByText(t('auth.captcha-verify-button'))).toBeInTheDocument()

    let promise: Promise<string> | undefined
    await act(async () => {
      promise = ref.current?.execute()
      expect(mockLoadScript).toBeCalledWith(
        'https://cstaticdun.126.net/load.min.js',
      )
      await waitFor(() => expect(onReady).toBeDefined())

      const instance = { popUp: jest.fn() }
      onReady(instance)
      expect(instance.popUp).toBeCalled()

      config.onVerify(null, { validate: 'v01' })
      await expect(promise).resolves.toBe(JSON.stringify({ validate: 'v01' }))
    })
    expect(getByText(t('auth.captcha-verified'))).toBeInTheDocument()
  })

  it('reset clears the validate value', async () => {
    const ref = React.createRef<Captcha>()
    const { getByText } = render(<Captcha ref={ref} />)

    let promise: Promise<string> | undefined
    await act(async () => {
      promise = ref.current?.execute()
      await waitFor(() => expect(onReady).toBeDefined())
      onReady({ popUp: jest.fn() })
      config.onVerify(null, { validate: 'v01' })
      await promise
    })

    act(() => ref.current?.reset())
    expect(getByText(t('auth.captcha-verify-button'))).toBeInTheDocument()
  })
})

describe('cloudflare turnstile', () => {
  beforeEach(() => {
    window.blessing.extra = {
      captcha_provider: 'turnstile',
      turnstile: 'sitekey',
    }
    mockLoadScript.mockResolvedValue(undefined)
  })

  it('render the widget and retrieve the token', async () => {
    const renderWidget = jest.fn(
      (_el: HTMLElement, options: { callback: (token: string) => void }) => {
        options.callback('token')
        return 'widget-id'
      },
    )
    ;(window as any).turnstile = { render: renderWidget }

    const ref = React.createRef<Captcha>()
    render(<Captcha ref={ref} />)

    expect(mockLoadScript).toBeCalledWith(
      'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
    )
    await waitFor(() => expect(renderWidget).toBeCalled())
    expect(await ref.current?.execute()).toBe('token')
    expect(renderWidget).toBeCalledWith(
      expect.anything(),
      expect.objectContaining({ sitekey: 'sitekey' }),
    )
  })

  it('reset the widget', async () => {
    const renderWidget = jest.fn(
      (_el: HTMLElement, options: { callback: (token: string) => void }) => {
        options.callback('token')
        return 'widget-id'
      },
    )
    const reset = jest.fn()
    ;(window as any).turnstile = { render: renderWidget, reset }

    const ref = React.createRef<Captcha>()
    render(<Captcha ref={ref} />)
    await waitFor(() => expect(renderWidget).toBeCalled())
    await ref.current?.execute()

    ref.current?.reset()
    expect(reset).toBeCalledWith('widget-id')
  })
})
