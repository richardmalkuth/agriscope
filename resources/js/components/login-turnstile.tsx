import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';

type TurnstileApi = {
    render: (
        container: HTMLElement,
        options: {
            sitekey: string;
            action: string;
            callback: (token: string) => void;
            'expired-callback': () => void;
            'error-callback': () => void;
            'response-field': boolean;
            appearance: 'always';
            theme: 'auto';
        },
    ) => string;
    remove: (widget: string) => void;
};

let loading: Promise<TurnstileApi> | undefined;

function loadTurnstile() {
    if (loading) {
        return loading;
    }

    loading = new Promise<TurnstileApi>((resolve, reject) => {
        const browser = window as Window & {
            turnstile?: TurnstileApi;
            onAgriScopeTurnstileLoad?: () => void;
        };
        const script = document.createElement('script');
        script.src =
            'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=onAgriScopeTurnstileLoad';
        script.async = true;
        const fail = () => {
            window.clearTimeout(timeout);
            delete browser.onAgriScopeTurnstileLoad;
            script.remove();
            reject(new Error('Turnstile failed to load.'));
        };
        const timeout = window.setTimeout(fail, 15000);
        browser.onAgriScopeTurnstileLoad = () => {
            if (!browser.turnstile) {
                fail();
                return;
            }
            window.clearTimeout(timeout);
            delete browser.onAgriScopeTurnstileLoad;
            resolve(browser.turnstile);
        };
        script.addEventListener('error', fail, { once: true });
        document.head.append(script);
    }).catch((error: unknown) => {
        loading = undefined;
        throw error;
    });

    return loading;
}

export default function LoginTurnstile({
    siteKey,
    onToken,
}: {
    siteKey: string;
    onToken: (token: string) => void;
}) {
    const container = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        let active = true;
        let removeWidget: (() => void) | undefined;

        const fail = () => {
            if (active) {
                onToken('');
                setFailed(true);
            }
        };

        void loadTurnstile()
            .then((api) => {
                if (!active || !container.current) {
                    return;
                }
                const widget = api.render(container.current, {
                    sitekey: siteKey,
                    action: 'login',
                    theme: 'auto',
                    appearance: 'always',
                    'response-field': false,
                    callback: (token) => {
                        if (active) {
                            setFailed(false);
                            onToken(token);
                        }
                    },
                    'expired-callback': () => {
                        if (active) {
                            onToken('');
                        }
                    },
                    'error-callback': fail,
                });
                removeWidget = () => api.remove(widget);
            })
            .catch(fail);

        return () => {
            active = false;
            removeWidget?.();
        };
    }, [attempt, onToken, siteKey]);

    return (
        <div className="grid gap-2">
            <div ref={container} />
            {failed && (
                <div className="grid justify-items-start gap-2">
                    <p role="alert" className="text-sm text-destructive">
                        The sign-in security check could not load.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            setFailed(false);
                            setAttempt((current) => current + 1);
                        }}
                    >
                        Retry security check
                    </Button>
                </div>
            )}
        </div>
    );
}
