declare module 'h5p-standalone' {
    export interface H5POptions {
        h5pJsonPath: string;
        frameJs?: string;
        frameCss?: string;
        librariesPath?: string;
        contentJsonPath?: string;
        frame?: boolean;
        copyright?: boolean;
        export?: boolean;
        icon?: boolean;
        embed?: boolean;
        contentUserData?: Array<{ state: string }>;
    }

    export class H5P {
        constructor(element: HTMLElement, options: H5POptions);
    }
}
