/**
 * Every server action as `module → actions`, the names `actions.<module>.<action>` accepts at compile time.
 * Held equal to `ActionRegistry::all()` through `tests/Unit/Platform/fixtures/actions.json` (PHPUnit checks the registry
 * against it, `actions.test.ts` checks this list against it).
 */
export const ACTION_NAMES = {
    account: ['changePassword', 'confirmPassword', 'deleteAccount', 'updateProfile'],
    ai: ['generate', 'saveSettings', 'test'],
    auth: ['forgotPassword', 'login', 'logout', 'resetPassword', 'sendVerificationEmail'],
    carousels: ['create', 'delete', 'duplicate', 'placement', 'reorder', 'update'],
    departments: ['create', 'delete', 'update'],
    directories: ['create', 'delete'],
    downloads: ['create', 'delete'],
    footer: ['save'],
    media: ['list'],
    members: ['create', 'delete', 'reorder', 'update'],
    navlinks: ['create', 'delete', 'reorder', 'update', 'useDefaultMenu'],
    pages: ['assignRole', 'delete', 'preview', 'save'],
    posts: ['create', 'delete', 'update'],
    users: ['create', 'delete', 'update'],
} as const;

export type ActionModules = typeof ACTION_NAMES;
