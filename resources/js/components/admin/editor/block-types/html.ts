import { CodeXml } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import HtmlPanel from '../inspector/panels/HtmlPanel.svelte';

export const editor: EditorBlockType<'html'> = { icon: CodeXml, inspector: HtmlPanel };
