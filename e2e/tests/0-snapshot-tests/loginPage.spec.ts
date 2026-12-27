import { test } from '@/utils/etest'
import { expect } from '@playwright/test'

// PfadiMH fork: the OIDC-only login page has no password form to screenshot
// (upstream's baseline images show it), so only check that it renders.
test('renders login page', async ({ loginPage }) => {
  await loginPage.open()

  await expect(loginPage.loginButton).toBeVisible()
})
