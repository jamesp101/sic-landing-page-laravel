import { LayoutGrid } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import DepartmentCardsPanel from '../inspector/panels/DepartmentCardsPanel.svelte';

export const editor: EditorBlockType<'department-cards'> = { icon: LayoutGrid, inspector: DepartmentCardsPanel };
