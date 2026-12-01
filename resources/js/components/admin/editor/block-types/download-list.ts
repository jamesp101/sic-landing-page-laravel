import { FileDown } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import DownloadListPanel from '../inspector/panels/DownloadListPanel.svelte';

export const editor: EditorBlockType<'download-list'> = { icon: FileDown, inspector: DownloadListPanel };
