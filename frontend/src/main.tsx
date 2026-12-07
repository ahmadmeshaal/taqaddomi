import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'

// Invitation fragments are removed before React or any authentication request runs.
let invitationToken = ''
const enrollmentSecret = { read: () => invitationToken, clear: () => { invitationToken = '' } }
if (location.pathname === '/admin/enrollment') {
  invitationToken = new URLSearchParams(location.hash.slice(1)).get('token') ?? ''
  history.replaceState(history.state, '', location.pathname)
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <App enrollmentSecret={enrollmentSecret} />
  </StrictMode>,
)
