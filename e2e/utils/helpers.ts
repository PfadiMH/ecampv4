import {
  expect,
  request,
  test,
  type APIRequestContext,
  type Page,
} from '@playwright/test'
export const API_ROOT_URL = process.env.API_ROOT_URL || 'http://localhost:3000/api'
export const API_ROOT_URL_CACHED =
  process.env.API_ROOT_URL_CACHED || 'http://localhost:3004'
export const FRONTEND_URL = process.env.FRONTEND_URL || 'http://localhost:3000'
export const CACHE_PURGE_URL = process.env.CACHE_PURGE_URL || 'http://localhost:3005'

// eCamp3 login is OIDC-only. In CI/dev a mock OIDC provider (mock-oauth2-server,
// see docker-compose.ci.yml / docker-compose.override.yml) stands in for a real
// identity provider. Its `username` form field becomes the OIDC subject and the
// `email` claim is matched to the seeded eCamp3 account, so logging in is just a
// matter of driving the provider's interactive login form.

/**
 * Authenticate an APIRequestContext by replaying the OIDC redirect flow over HTTP,
 * leaving the API's session cookies in the context's cookie jar. Unlike the old
 * password login, this supports any seeded user via their email.
 */
export async function login(
  request: APIRequestContext,
  identifier: string,
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  password: string = 'test'
) {
  // 1. Start the flow at the API; it redirects to the provider's authorize URL
  //    and sets the OIDC state cookie on this context.
  const start = await request.get(
    `${API_ROOT_URL}/auth/oidc?callback=${encodeURIComponent(`${FRONTEND_URL}/`)}`,
    { maxRedirects: 0 }
  )
  const authorizeUrl = start.headers()['location']
  expect(authorizeUrl, 'OIDC start should redirect to the provider').toBeTruthy()

  // 2. Submit the user selection to the mock provider. It issues an authorization
  //    code and redirects back to the API callback.
  const authorize = await request.post(authorizeUrl, {
    form: {
      username: identifier,
      claims: JSON.stringify({ email: identifier }),
    },
    maxRedirects: 0,
  })
  const callbackUrl = authorize.headers()['location']
  expect(callbackUrl, 'provider should redirect back to the API callback').toBeTruthy()

  // 3. Hit the API callback. The authenticator exchanges the code, resolves the
  //    user and sets the session cookies on this context.
  const callback = await request.get(callbackUrl, { maxRedirects: 0 })
  expect(
    [301, 302, 303],
    `OIDC callback should redirect after login (got ${callback.status()})`
  ).toContain(callback.status())
}

/**
 * Log in through the browser via the OIDC flow and leave the session cookie on the
 * page. `user` is the seeded user's email, which must appear in the mock provider's
 * login page (infra/mock-oidc/login.html).
 */
export async function loginAndSetCookie(
  page: Page,
  _: unknown,
  user: string,
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  password: string = 'test'
) {
  // '/' redirects unauthenticated users to '/login'.
  await page.goto('/login')
  // Start the OIDC redirect to the mock provider.
  await page.locator('.ec-login-button').click()
  // On the provider's login page, pick the user whose email claim matches.
  await page.locator(`form:has(input[value*="${user}"]) button`).click()
  await page.waitForURL('**/camps', { timeout: 60000 })
}

export async function getAuthContext(user: string): Promise<APIRequestContext> {
  const defaultRequest = await request.newContext()
  await login(defaultRequest, user)
  const state = await defaultRequest.storageState()
  await defaultRequest.dispose()
  return await request.newContext({
    storageState: state,
  })
}

export { getPdfProperties } from './getPdfProperties'

export async function expectCacheHeader(
  request: APIRequestContext,
  uri: string,
  expectedHeader: string
) {
  await test.step(
    `Check Header: ${expectedHeader}`,
    async () => {
      const response = await request.get(`${API_ROOT_URL_CACHED}${uri}.jsonhal`)
      expect(response.headers()['x-cache']).toBe(expectedHeader)
    },
    { box: true }
  )
}

export async function expectCacheHit(request: APIRequestContext, uri: string) {
  await test.step(
    'Expect Cache HIT',
    async () => {
      await expectCacheHeader(request, uri, 'HIT')
    },
    { box: true }
  )
}

export async function expectCacheMiss(request: APIRequestContext, uri: string) {
  await test.step(
    'Expect Cache MISS',
    async () => {
      await expectCacheHeader(request, uri, 'MISS')
    },
    { box: true }
  )
}

export async function expectCachePass(request: APIRequestContext, uri: string) {
  await test.step(
    'Expect Cache PASS',
    async () => {
      await expectCacheHeader(request, uri, 'PASS')
    },
    { box: true }
  )
}

export async function waitForCacheMiss(request: APIRequestContext, uri: string) {
  await test.step(
    `Wait for Cache MISS on ${uri}`,
    async () => {
      await expect
        .poll(
          async () => {
            const response = await request.get(`${API_ROOT_URL_CACHED}${uri}.jsonhal`)
            return response.headers()['x-cache']
          },
          { timeout: 10000 }
        )
        .toBe('MISS')
    },
    { box: true }
  )
}

/**
 * Removes all responses from the cache. Responses are shared between users and stay cached for a long time,
 * so a test can only expect a cache miss for a response after purging the cache.
 */
export async function purgeCache() {
  await test.step(
    'Purge cache',
    async () => {
      const purgeContext = await request.newContext()
      const response = await purgeContext.fetch(CACHE_PURGE_URL, { method: 'PURGEALL' })
      expect(response.status()).toBe(200)
      await purgeContext.dispose()
    },
    { box: true }
  )
}

/**
 * Asks the API (not the cache) whether the user of the request may read the resource with the given IRI.
 * The cache uses this to decide whether it may serve a cached response, which delegates its security to the
 * resource, to the user.
 */
export async function apiCheckAccess(request: APIRequestContext, iri?: string) {
  return await request.get(`${API_ROOT_URL}/authorization/check_access`, {
    params: iri === undefined ? {} : { iri },
  })
}

/**
 * Status and cache result of a request through the cache. The access check is made on a cache hit,
 * it is only present if the response is delegating its security to a resource.
 */
export async function getCacheInfo(request: APIRequestContext, uri: string) {
  const response = await apiGet(request, uri)
  const headers = response.headers()
  return {
    status: response.status(),
    cache: headers['x-cache'],
    accessCheck: headers['x-cache-access-check'],
  }
}

export async function apiGet(request: APIRequestContext, uri: string) {
  return await request.get(`${API_ROOT_URL_CACHED}${uri}.jsonhal`)
}

export async function apiPatch(
  request: APIRequestContext,
  uri: string,
  body: Record<string, unknown>
) {
  return await request.patch(`${API_ROOT_URL_CACHED}${uri}.jsonhal`, {
    data: body,
    headers: {
      'Content-Type': 'application/merge-patch+json',
    },
  })
}

export async function apiPost(
  request: APIRequestContext,
  uri: string,
  body: Record<string, unknown>
) {
  return await request.post(`${API_ROOT_URL_CACHED}${uri}.jsonhal`, {
    data: body,
    headers: {
      'Content-Type': 'application/hal+json',
    },
  })
}

export async function apiDelete(request: APIRequestContext, uri: string) {
  return await request.delete(`${API_ROOT_URL_CACHED}${uri}.jsonhal`)
}

export async function createCampViaUI(page: Page, campTitle: string): Promise<string> {
  const tomorrow = new Date()
  tomorrow.setDate(tomorrow.getDate() + 1)
  const in2Days = new Date()
  in2Days.setDate(in2Days.getDate() + 2)

  await page.goto('/camps')
  const createCampButton = page.getByTestId('create-camp-button')
  await expect(createCampButton).toBeVisible({ timeout: 10_000 })
  await createCampButton.click()

  await page.locator('[data-testid="create-camp-title-input"] input').fill(campTitle)
  await page
    .locator('[data-testid="start-date-picker"] input')
    .fill(tomorrow.toLocaleDateString('de-CH'))
  await page
    .locator('[data-testid="end-date-picker"] input')
    .fill(in2Days.toLocaleDateString('de-CH'))

  await page.getByTestId('create-camp-next-step').click()

  const prototypeSelect = page.locator('div.v-input[data-testid="prototype-select"]')
  await expect(prototypeSelect).toBeVisible({ timeout: 10_000 })
  await prototypeSelect.click()
  await expect(page.locator('.v-overlay--active')).toBeVisible({ timeout: 10000 })
  await page.locator('.v-overlay--active').getByText('Keine Vorlage').click()
  await expect(
    page.getByText('Achtung: Du hast "Keine Vorlage" ausgewählt.')
  ).toBeVisible()
  await expect(page.locator('.v-overlay')).not.toBeVisible({ timeout: 10000 })

  await page.getByTestId('create-camp-button').click()
  await expect(page).toHaveURL((url) => url.pathname.endsWith('/admin/info'), {
    timeout: 30000,
  })

  return page.url().replace(/\/info$/, '')
}
