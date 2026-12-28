import { expect } from '@playwright/test'
import { test } from '@/utils/etest'

test('renders profile page', async ({ page, loginPage, profilePage }) => {
  await loginPage.open()
  await loginPage.loginToCampList()
  await profilePage.goto()

  // The mouse still rests where the login button was clicked. Move it off the form,
  // otherwise the field below it is rendered in its hover state.
  await page.mouse.move(0, 0)
  await expect(profilePage.content).toHaveScreenshot()
})
