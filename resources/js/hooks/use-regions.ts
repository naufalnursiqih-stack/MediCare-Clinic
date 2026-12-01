import { useEffect, useState } from 'react';

import type { Region } from '@/types';

const REGION_API_URL = 'https://www.emsifa.com/api-wilayah-indonesia/v2';

type RegionList = {
    items: Region[];
    isLoading: boolean;
    error: string;
};

/**
 * Mengambil daftar wilayah dari API wilayah Indonesia.
 *
 * @param endpoint contoh: `provinces`, `regencies/11`. Isi `null` bila
 *                 wilayah induknya belum dipilih (daftar akan dikosongkan).
 * @param errorMessage pesan yang ditampilkan bila request gagal.
 */
function useRegionList(endpoint: string | null, errorMessage: string): RegionList {
    const [items, setItems] = useState<Region[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        setItems([]);
        setError('');

        if (!endpoint) {
            setIsLoading(false);
            return;
        }

        const controller = new AbortController();
        setIsLoading(true);

        fetch(`${REGION_API_URL}/${endpoint}.json`, { signal: controller.signal })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(errorMessage);
                }

                return response.json() as Promise<{ data: Region[] }>;
            })
            .then((result) => setItems(result.data))
            .catch(() => {
                if (!controller.signal.aborted) {
                    setError(errorMessage);
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            });

        return () => controller.abort();
    }, [endpoint, errorMessage]);

    return { items, isLoading, error };
}

export type SelectedRegionIds = {
    provinceId: string;
    regencyId: string;
    districtId: string;
};

/**
 * Data wilayah berjenjang: provinsi → kabupaten/kota → kecamatan → kelurahan/desa.
 * Setiap tingkat hanya dimuat setelah tingkat di atasnya dipilih.
 */
export function useRegions({ provinceId, regencyId, districtId }: SelectedRegionIds) {
    const provinces = useRegionList('provinces', 'Data provinsi gagal dimuat. Silakan coba kembali.');
    const regencies = useRegionList(
        provinceId ? `regencies/${provinceId}` : null,
        'Data kabupaten/kota gagal dimuat.',
    );
    const districts = useRegionList(regencyId ? `districts/${regencyId}` : null, 'Data kecamatan gagal dimuat.');
    const villages = useRegionList(districtId ? `villages/${districtId}` : null, 'Data kelurahan/desa gagal dimuat.');

    const all = [provinces, regencies, districts, villages];

    return {
        provinces,
        regencies,
        districts,
        villages,
        isLoading: all.some((list) => list.isLoading),
        error: all.find((list) => list.error)?.error ?? '',
    };
}
