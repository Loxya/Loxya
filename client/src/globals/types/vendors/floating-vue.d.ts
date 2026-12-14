import type { Placement } from 'floating-vue';

declare module 'floating-vue' {
    export type TooltipOptions = {
        content: string,
        placement?: Placement,
        container?: string | HTMLElement | false,
        theme?: 'warning' | 'danger',
    };
}
