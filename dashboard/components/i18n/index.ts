import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';

export type Locale = 'en' | 'de';
export type Dictionary = { en: Record<string, string>; de?: Record<string, string> };

const supported: Locale[] = ['en', 'de'];

export const fallbackLocale = (): Locale => {
    const element = typeof document !== 'undefined' ? document.getElementById('techtyl-locale') : null;
    const value = element ? element.getAttribute('data-locale') || '' : '';

    return (supported as string[]).includes(value) ? (value as Locale) : 'en';
};

export const resolveLocale = (userLanguage?: string | null): Locale => {
    const language = (userLanguage || '').slice(0, 2).toLowerCase();

    return language === 'de' ? 'de' : fallbackLocale();
};

export const translate = (
    texts: Dictionary,
    locale: Locale,
    key: string,
    replace: Record<string, string | number> = {}
): string => {
    let text = (locale === 'de' && texts.de && texts.de[key]) || texts.en[key] || key;
    Object.keys(replace).forEach((placeholder) => {
        text = text.split(':' + placeholder).join(String(replace[placeholder]));
    });

    return text;
};

export const useLocale = (): Locale => {
    const language = useStoreState((state: ApplicationStore) => state.user.data?.language);

    return resolveLocale(language);
};

export const useT = (texts: Dictionary) => {
    const locale = useLocale();

    return (key: string, replace?: Record<string, string | number>) => translate(texts, locale, key, replace);
};

export const useGuestT = (texts: Dictionary) => {
    const locale = fallbackLocale();

    return (key: string, replace?: Record<string, string | number>) => translate(texts, locale, key, replace);
};
