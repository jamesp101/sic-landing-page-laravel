import { Newspaper } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import PostListPanel from '../inspector/panels/PostListPanel.svelte';

export const editor: EditorBlockType<'post-list'> = { icon: Newspaper, inspector: PostListPanel };
