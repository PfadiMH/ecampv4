import { expect } from '@playwright/test'
import { test } from '@/utils/etest'
import { loginAndSetCookie } from '@/utils/helpers'
import { bipiUser } from '@/utils/constants'

test.describe('Login test', { tag: '@mature' }, () => {
  test('displays the login page', async ({ page }) => {
    // '/' redirects unauthenticated users to the OIDC-only login page.
    await page.goto('/')
    await expect(page.locator('.ec-login-button')).toBeVisible()
  })

  test('can login with default user', async ({ page }) => {
    await loginAndSetCookie(page, null, bipiUser)

    await expect(page).toHaveURL((url) => url.pathname === '/camps')
    await expect(page.getByRole('heading', { name: 'Meine Lager' })).toBeVisible()
    await expect(page.getByText('GRGR', { exact: true })).toBeVisible()
    await expect(page.getByText('Harry Potter Lager', { exact: true })).toBeVisible()
  })
})

test.describe('Login test through page objects', () => {
  test('displays the login page via page objects', async ({ loginPage }) => {
    await loginPage.open()

    await expect(loginPage.locator).toContainText('Login')
    await expect(loginPage.locator).toContainText(
      'This is the development version of eCamp v3.'
    )
    await expect(loginPage.locator).toContainText('Register now')
  })

  test('can login with default user via page objects', async ({ loginPage }) => {
    await loginPage.open()
    const campListPage = await loginPage.loginToCampList(bipiUser)

    await expect(campListPage.loggedInUserButton('Bi-Pi')).toBeVisible()
    await expect(campListPage.heading).toBeVisible()
    await expect(campListPage.campTitle('GRGR')).toBeVisible()
    await expect(campListPage.campTitle('Harry Potter Lager')).toBeVisible()
  })
})
