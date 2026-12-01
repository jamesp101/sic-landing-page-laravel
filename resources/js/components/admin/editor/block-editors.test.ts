import { GalleryHorizontal } from '@lucide/svelte';
import { expect, test } from 'vitest';
import { BLOCK_TYPES } from '@/lib/blocks/registry';
import { EDITOR_BLOCKS } from './block-editors';
import CarouselBlockPanel from './inspector/panels/CarouselBlockPanel.svelte';

test('every Block type has an editor entry', () => {
    expect(Object.keys(EDITOR_BLOCKS).sort()).toEqual([...BLOCK_TYPES].sort());
});

test('the Carousel Block opens its Slides from its own panel', () => {
    expect(EDITOR_BLOCKS.carousel.icon).toBe(GalleryHorizontal);
    expect(EDITOR_BLOCKS.carousel.inspector).toBe(CarouselBlockPanel);
});
