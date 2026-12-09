import { cn } from '@/lib/utils';
import { MapPin } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export type MapMarker = { index: number; lat: number; lng: number; label: string };

/* Minimal typings for the parts of the Google Maps JS API used here (no @types package needed). */
type LatLngLiteral = { lat: number; lng: number };
type GMap = {
    fitBounds(bounds: unknown, padding?: number): void;
    panTo(p: LatLngLiteral): void;
    setZoom(z: number): void;
    setCenter(p: LatLngLiteral): void;
};
type GMaps = {
    Map: new (el: HTMLElement, opts: Record<string, unknown>) => GMap;
    LatLngBounds: new () => { extend(p: LatLngLiteral): void };
    LatLng: new (lat: number, lng: number) => unknown;
    OverlayView: new () => OverlayBase;
};
type OverlayBase = {
    setMap(map: GMap | null): void;
    getPanes(): { overlayMouseTarget: HTMLElement } | null;
    getProjection(): { fromLatLngToDivPixel(p: unknown): { x: number; y: number } | null } | null;
};
type MarkerOverlay = OverlayBase & { el: HTMLButtonElement };

declare global {
    interface Window {
        google?: { maps: GMaps & { importLibrary(name: string): Promise<Partial<GMaps>> } };
        __lpMapsReady?: () => void;
    }
}

let loader: Promise<GMaps> | null = null;

/** Loads the Maps JavaScript API once per page. */
function loadGoogleMaps(apiKey: string, language: string): Promise<GMaps> {
    loader ??= new Promise<GMaps>((resolve, reject) => {
        // Google's recommended async loading: the classes come from importLibrary once the API is ready.
        window.__lpMapsReady = () => {
            const g = window.google!.maps;
            Promise.all([g.importLibrary('core'), g.importLibrary('maps')])
                .then(([core, maps]) => resolve({ ...core, ...maps } as GMaps))
                .catch(reject);
        };
        const s = document.createElement('script');
        s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&language=${language}&region=AE&loading=async&callback=__lpMapsReady`;
        s.async = true;
        s.onerror = () => {
            loader = null;
            reject(new Error('Google Maps failed to load'));
        };
        document.head.appendChild(s);
    });
    return loader;
}

const MARKER_BASE =
    'absolute flex size-11 -translate-x-1/2 -translate-y-full cursor-pointer items-center justify-center rounded-full rounded-br-none border-[3px] border-white text-lg font-extrabold text-white shadow-lg transition-transform rotate-45 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white';

function styleMarker(el: HTMLButtonElement, active: boolean) {
    el.className = cn(MARKER_BASE, active ? 'bg-ink z-10 scale-125' : 'bg-brand hover:scale-110');
}

/** A gold numbered pin drawn as HTML on top of the map (works without a Map ID). */
function createMarker(maps: GMaps, map: GMap, m: MapMarker, onClick: () => void): MarkerOverlay {
    const overlay = new maps.OverlayView() as MarkerOverlay & {
        onAdd(): void;
        draw(): void;
        onRemove(): void;
    };
    const el = document.createElement('button');
    el.type = 'button';
    el.setAttribute('aria-label', m.label);
    const num = document.createElement('span');
    num.className = '-rotate-45';
    num.textContent = String(m.index + 1);
    el.appendChild(num);
    styleMarker(el, false);
    el.addEventListener('click', (e) => {
        e.stopPropagation();
        onClick();
    });
    overlay.el = el;
    const position = new maps.LatLng(m.lat, m.lng);
    overlay.onAdd = () => overlay.getPanes()?.overlayMouseTarget.appendChild(el);
    overlay.draw = () => {
        const p = overlay.getProjection()?.fromLatLngToDivPixel(position);
        if (p) {
            el.style.left = `${p.x}px`;
            el.style.top = `${p.y - 9}px`;
        }
    };
    overlay.onRemove = () => el.remove();
    overlay.setMap(map);
    return overlay;
}

export function LocationMap({
    apiKey,
    language,
    markers,
    active,
    onSelect,
    fallbackEmbedUrl,
    title,
    className,
}: {
    apiKey: string;
    language: string;
    markers: MapMarker[];
    active: number | null;
    onSelect: (index: number) => void;
    fallbackEmbedUrl: string;
    title: string;
    className?: string;
}) {
    const box = useRef<HTMLDivElement>(null);
    const mapRef = useRef<{ maps: GMaps; map: GMap; overlays: MarkerOverlay[] } | null>(null);
    const onSelectRef = useRef(onSelect);
    onSelectRef.current = onSelect;
    const [failed, setFailed] = useState(false);
    const useApi = !!apiKey && markers.length > 0 && !failed;
    const markersKey = JSON.stringify(markers);

    const fitAll = () => {
        const r = mapRef.current;
        if (!r) return;
        if (markers.length === 1) {
            r.map.setCenter({ lat: markers[0].lat, lng: markers[0].lng });
            r.map.setZoom(14);
            return;
        }
        const bounds = new r.maps.LatLngBounds();
        markers.forEach((m) => bounds.extend({ lat: m.lat, lng: m.lng }));
        r.map.fitBounds(bounds, 70);
    };

    // Load the map only when the section is about to scroll into view (saves page speed and map loads).
    useEffect(() => {
        if (!useApi || !box.current) return;
        let cancelled = false;
        const el = box.current;
        const io = new IntersectionObserver(
            (entries) => {
                if (!entries.some((e) => e.isIntersecting)) return;
                io.disconnect();
                loadGoogleMaps(apiKey, language)
                    .then((maps) => {
                        if (cancelled) return;
                        const map = new maps.Map(el, {
                            center: { lat: markers[0].lat, lng: markers[0].lng },
                            zoom: 12,
                            mapTypeControl: true,
                            streetViewControl: false,
                            fullscreenControl: true,
                            gestureHandling: 'cooperative',
                        });
                        const overlays = markers.map((m) => createMarker(maps, map, m, () => onSelectRef.current(m.index)));
                        mapRef.current = { maps, map, overlays };
                        fitAll();
                    })
                    .catch(() => !cancelled && setFailed(true));
            },
            { rootMargin: '400px' },
        );
        io.observe(el);
        return () => {
            cancelled = true;
            io.disconnect();
            mapRef.current?.overlays.forEach((o) => o.setMap(null));
            mapRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [useApi, apiKey, language, markersKey]);

    // Follow the selected card: zoom to its marker, or show all markers again.
    useEffect(() => {
        const r = mapRef.current;
        if (!r) return;
        r.overlays.forEach((o, i) => styleMarker(o.el, markers[i]?.index === active));
        const m = markers.find((x) => x.index === active);
        if (m) {
            r.map.panTo({ lat: m.lat, lng: m.lng });
            r.map.setZoom(15);
        } else {
            fitAll();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [active, markersKey]);

    if (useApi) return <div ref={box} className={cn('bg-stone', className)} role="region" aria-label={title} />;

    if (fallbackEmbedUrl)
        return (
            <iframe
                src={fallbackEmbedUrl}
                title={title}
                loading="lazy"
                referrerPolicy="no-referrer-when-downgrade"
                className={cn('border-0', className)}
                allowFullScreen
            />
        );

    return (
        <div className={cn('bg-stone flex flex-col items-center justify-center gap-3 text-center', className)}>
            <MapPin className="text-gold size-11" aria-hidden />
            <p className="text-ink text-[17px] font-bold">{title}</p>
        </div>
    );
}
