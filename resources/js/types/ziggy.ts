import { Config, RouteParams } from 'ziggy-js';

type Scalar = string | number;
type Params = RouteParams<string> | Scalar | Scalar[] | Record<string, unknown> | undefined;

declare global {
    function route(): Config;
    function route(name: string, params?: Params, absolute?: boolean): string;
}

declare module 'vue' {
    interface ComponentCustomProperties {
        route: typeof route;
    }
}

export {};
