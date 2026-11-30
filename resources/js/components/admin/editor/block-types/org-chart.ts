import { Network } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import OrgChartPanel from '../inspector/panels/OrgChartPanel.svelte';

export const editor: EditorBlockType<'org-chart'> = { icon: Network, inspector: OrgChartPanel };
