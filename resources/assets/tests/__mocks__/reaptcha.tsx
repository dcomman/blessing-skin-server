import React from 'react'

interface ReaptchaProps {
  onVerify: (token: string) => void
}

class Reaptcha extends React.Component<ReaptchaProps> {
  execute() {
    this.props.onVerify('token')
  }

  reset() {}

  render() {
    return <></>
  }
}

export default Reaptcha
