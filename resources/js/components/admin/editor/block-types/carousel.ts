import { GalleryHorizontal } from '@lucide/svelte';
import type { EditorBlockType } from '../block-editors';
import CarouselBlockPanel from '../inspector/panels/CarouselBlockPanel.svelte';

export const editor: EditorBlockType<'carousel'> = { icon: GalleryHorizontal, inspector: CarouselBlockPanel };
