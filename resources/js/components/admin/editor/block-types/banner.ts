import { PanelTop } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import BannerPanel from '../inspector/panels/BannerPanel.svelte';

export const editor: EditorBlockType<'banner'> = { icon: PanelTop, inspector: BannerPanel };
