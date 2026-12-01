import { store } from '@/state';
import { Locale, resolveLocale, translate, useT } from '@blueprint/extensions/techtyl/i18n';
import texts from '@blueprint/extensions/techtyl/i18n/tools';

export type Translate = (key: string, replace?: Record<string, string | number>) => string;

export const useToolsT = (): Translate => useT(texts);

export const currentLocale = (): Locale => {
    const user = store.getState().user.data;

    return resolveLocale(user ? user.language : undefined);
};

export const tt: Translate = (key, replace) => translate(texts, currentLocale(), key, replace);
