import { expect, Locator, Page } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'
import { CampListPage } from '@/utils/fixtures/pageObjects/campListPage'
import { bipiUser } from '@/utils/constants'

export const loginPageFixture = {
  loginPage: async (
    { page }: { page: Page },
    use: (loginPage: LoginPage) => Promise<void>
  ) => {
    await use(new LoginPage(page))
  },
}

export type LoginPageFixtureType = {
  loginPage: LoginPage
}

/**
 * PfadiMH fork: login is OIDC-only. The login page has a single SSO button that
 * redirects to the (mock) identity provider, where the user is picked.
 */
export class LoginPage {
  constructor(
    private readonly _page: Page,
    private readonly _loginButton = _page.locator('.ec-login-button')
  ) {}

  @boxedStep
  async open() {
    await this._page.goto('/login', { timeout: 30_000 })
    return this.loaded()
  }

  @boxedStep
  async loaded() {
    await expect(this._loginButton).toBeVisible()
    return this
  }

  @boxedStep
  async loginToCampList(user: string = bipiUser) {
    await this.loaded()
    await this._loginButton.click()
    // On the mock provider's login page, pick the user whose email claim matches.
    await this._page.locator(`form:has(input[value*="${user}"]) button`).click()
    const campListPage = new CampListPage(this._page)
    await campListPage.loaded()
    return campListPage
  }

  get locator(): Locator {
    return this._page.locator('body')
  }

  get loginButton(): Locator {
    return this._loginButton
  }
}
