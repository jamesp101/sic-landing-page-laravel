import { Link } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import LinkPanel from '../inspector/panels/LinkPanel.svelte';

export const editor: EditorBlockType<'link'> = { icon: Link, inspector: LinkPanel };
