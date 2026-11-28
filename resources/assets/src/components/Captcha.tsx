/** @jsxImportSource @emotion/react */
import * as React from 'react'
import Reaptcha from 'reaptcha'
import { emit, on } from '@/scripts/event'
import { t } from '@/scripts/i18n'
import loadScript from '@/scripts/load-script'
import * as cssUtils from '@/styles/utils'

const eventId = Symbol()

export type CaptchaProvider =
  | 'builtin'
  | 'recaptcha'
  | 'tcaptcha'
  | 'necaptcha'
  | 'turnstile'

type State = {
  value: string
  time: number
  turnstileToken: string
  tcToken: string
  neValidate: string
}

class Captcha extends React.Component<Record<string, unknown>, State> {
  state: State
  ref: React.MutableRefObject<Reaptcha | null>
  turnstileRef: React.MutableRefObject<HTMLDivElement | null>
  turnstileId: string | undefined
  neInstance: { popUp: () => void } | null

  constructor(props: Record<string, unknown>) {
    super(props)
    this.state = {
      value: '',
      time: Date.now(),
      turnstileToken: '',
      tcToken: '',
      neValidate: '',
    }
    this.ref = React.createRef()
    this.turnstileRef = React.createRef()
    this.neInstance = null
  }

  get provider(): CaptchaProvider {
    return blessing.extra.captcha_provider || 'builtin'
  }

  componentDidMount() {
    if (this.provider === 'turnstile') {
      loadScript(
        'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
      ).then(() => {
        const el = this.turnstileRef.current
        if (!el || !(window as any).turnstile) return
        this.turnstileId = (window as any).turnstile.render(el, {
          sitekey: blessing.extra.turnstile,
          callback: (token: string) => this.setState({ turnstileToken: token }),
          'expired-callback': () => this.setState({ turnstileToken: '' }),
        })
      })
    }
  }

  execute = async () => {
    switch (this.provider) {
      case 'recaptcha': {
        const recaptcha = this.ref.current
        if (recaptcha && blessing.extra.invisible) {
          return new Promise<string>((resolve) => {
            const off = on(eventId, (value: string) => {
              resolve(value)
              off()
            })
            recaptcha.execute()
          })
        }
        return this.state.value
      }
      case 'turnstile':
        return this.state.turnstileToken
      case 'tcaptcha':
        return this.showTcaptcha()
      case 'necaptcha':
        return this.showNecaptcha()
      default:
        return this.state.value
    }
  }

  reset = () => {
    switch (this.provider) {
      case 'recaptcha': {
        const recaptcha = this.ref.current
        if (recaptcha) {
          recaptcha.reset()
        }
        break
      }
      case 'turnstile':
        if ((window as any).turnstile && this.turnstileId !== undefined) {
          ;(window as any).turnstile.reset(this.turnstileId)
        }
        break
      case 'tcaptcha':
        this.setState({ tcToken: '' })
        break
      case 'necaptcha':
        this.setState({ neValidate: '' })
        break
      default:
        this.setState({ time: Date.now() })
    }
  }

  showTcaptcha = () =>
    new Promise<string>((resolve, reject) => {
      loadScript('https://turing.captcha.qcloud.com/TCaptcha.js')
        .then(() => {
          const TencentCaptcha = (window as any).TencentCaptcha
          if (!TencentCaptcha) {
            reject(new Error('TCaptcha is not available'))
            return
          }
          const captcha = new TencentCaptcha(
            blessing.extra.tcaptcha,
            (res: { ret: number; ticket: string; randstr: string }) => {
              if (res.ret === 0) {
                const token = JSON.stringify({
                  ticket: res.ticket,
                  randstr: res.randstr,
                })
                this.setState({ tcToken: token })
                resolve(token)
              }
            },
          )
          captcha.show()
        })
        .catch(reject)
    })

  showNecaptcha = () =>
    new Promise<string>((resolve, reject) => {
      loadScript('https://cstaticdun.126.net/load.min.js')
        .then(() => {
          const initNECaptcha = (window as any).initNECaptcha
          if (!initNECaptcha) {
            reject(new Error('NECaptcha is not available'))
            return
          }
          initNECaptcha(
            {
              captchaId: blessing.extra.necaptcha,
              mode: 'popup',
              onVerify: (_err: unknown, data: { validate: string }) => {
                if (data && data.validate) {
                  const token = JSON.stringify({ validate: data.validate })
                  this.setState({ neValidate: token })
                  resolve(token)
                }
              },
            },
            (instance: { popUp: () => void }) => {
              this.neInstance = instance
              instance.popUp()
            },
            (error: unknown) => reject(error),
          )
        })
        .catch(reject)
    })

  handleValueChange = (event: React.ChangeEvent<HTMLInputElement>) => {
    this.setState({ value: event.target.value })
  }

  handleVerify = (value: string) => {
    emit(eventId, value)
    this.setState({ value })
  }

  handleRefresh = () => {
    this.setState({ time: Date.now() })
  }

  render() {
    switch (this.provider) {
      case 'recaptcha':
        return (
          <div className="mb-2">
            <Reaptcha
              ref={this.ref}
              sitekey={blessing.extra.recaptcha}
              size={blessing.extra.invisible ? 'invisible' : 'normal'}
              onVerify={this.handleVerify}
            />
          </div>
        )
      case 'turnstile':
        return (
          <div className="mb-2">
            <div ref={this.turnstileRef} />
          </div>
        )
      case 'tcaptcha':
        return (
          <div className="mb-2">
            <button
              type="button"
              className="btn btn-primary"
              onClick={() => this.showTcaptcha()}
            >
              {this.state.tcToken
                ? t('auth.captcha-verified')
                : t('auth.captcha-verify-button')}
            </button>
          </div>
        )
      case 'necaptcha':
        return (
          <div className="mb-2">
            <button
              type="button"
              className="btn btn-primary"
              onClick={() =>
                this.neInstance ? this.neInstance.popUp() : this.showNecaptcha()
              }
            >
              {this.state.neValidate
                ? t('auth.captcha-verified')
                : t('auth.captcha-verify-button')}
            </button>
          </div>
        )
      default:
        return (
          <div className="d-flex">
            <div className="form-group mb-3 mr-2">
              <input
                type="text"
                className="form-control"
                placeholder={t('auth.captcha')}
                required
                value={this.state.value}
                onChange={this.handleValueChange}
              />
            </div>
            <img
              src={`${blessing.base_url}/auth/captcha?v=${this.state.time}`}
              alt={t('auth.captcha')}
              css={cssUtils.pointerCursor}
              height={34}
              title={t('auth.change-captcha')}
              onClick={this.handleRefresh}
            />
          </div>
        )
    }
  }
}

export default Captcha
