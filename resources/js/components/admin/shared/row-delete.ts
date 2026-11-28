/**
 * Row deletes on admin list pages: server-rendered trigger buttons and one
 * `RowDeleteDialog` island per page, so a long list does not hydrate one component per row.
 * the trigger renders on the server, the dialog in the browser.
 */
/** Every kind of row a list page can delete; each has its text below and its action in `RowDeleteDialog`. */
export type RowDeleteKind = 'post' | 'page' | 'department' | 'user';

export interface RowDeleteText {
    /** Accessible name of the row's trigger button. */
    label: (name: string) => string;
    title: (name: string) => string;
    description: string;
}

export const ROW_DELETE: Record<RowDeleteKind, RowDeleteText> = {
    post: {
        label: (name) => `Delete post ${name}`,
        title: () => 'Delete this post?',
        description: 'The post and its highlight image will be permanently removed. This cannot be undone.',
    },
    page: {
        label: (name) => `Delete page ${name}`,
        title: () => 'Delete this page?',
        description:
            'The page, its sections and its image will be permanently removed. Navigation links to it are hidden. This cannot be undone.',
    },
    department: {
        label: (name) => `Delete ${name}`,
        title: (name) => `Delete ${name}?`,
        description:
            'The department, its pages, members, carousel slides and uploaded images will be permanently removed.',
    },
    user: {
        label: (name) => `Delete ${name}`,
        title: (name) => `Delete ${name}?`,
        description: 'The account, its sessions and content authored by this user will be permanently removed.',
    },
};

/** Attribute that marks a trigger button; its value is the `RowDeleteKind`. */
export const ROW_DELETE_ATTR = 'data-row-delete';
