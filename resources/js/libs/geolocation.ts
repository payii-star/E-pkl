export interface Coordinates {
    latitude: number
    longitude: number
    accuracy?: number
}

export interface TargetLocation {
    latitude: number
    longitude: number
    max_radius_meters: number
}

export const DEFAULT_ATTENDANCE_LOCATION: TargetLocation = {
    latitude: -7.2750211,
    longitude: 112.6469301,
    max_radius_meters: 50,
}

const EARTH_RADIUS_METERS = 6371000

function deg2rad(deg: number): number {
    return (deg * Math.PI) / 180
}

/**
 * Hitung jarak dua koordinat menggunakan rumus Haversine (dalam meter).
 */
export function calculateDistanceMeters(
    lat1: number,
    lng1: number,
    lat2: number,
    lng2: number
): number {
    const latDelta = deg2rad(lat2 - lat1)
    const lngDelta = deg2rad(lng2 - lng1)

    const a =
        Math.sin(latDelta / 2) ** 2 +
        Math.cos(deg2rad(lat1)) *
            Math.cos(deg2rad(lat2)) *
            Math.sin(lngDelta / 2) ** 2

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)))
    return EARTH_RADIUS_METERS * c
}

/**
 * Ambil posisi GPS perangkat saat ini via browser Geolocation API.
 */
export function getCurrentCoordinates(maximumAge = 0): Promise<Coordinates> {
    return new Promise((resolve, reject) => {
        if (typeof navigator === 'undefined' || !navigator.geolocation) {
            reject(new Error('Browser tidak mendukung deteksi lokasi GPS.'))
            return
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                resolve({
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                })
            },
            (err) => {
                if (err.code === err.PERMISSION_DENIED) {
                    reject(
                        new Error(
                            'Izin akses lokasi ditolak. Aktifkan izin lokasi/GPS di browser untuk melakukan absensi.'
                        )
                    )
                    return
                }
                if (err.code === err.POSITION_UNAVAILABLE) {
                    reject(
                        new Error(
                            'Lokasi GPS tidak tersedia. Pastikan GPS/layanan lokasi perangkat aktif.'
                        )
                    )
                    return
                }
                if (err.code === err.TIMEOUT) {
                    reject(
                        new Error(
                            'Waktu deteksi lokasi habis. Coba perbarui lokasi lagi.'
                        )
                    )
                    return
                }
                reject(new Error('Gagal mendeteksi lokasi perangkat.'))
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge,
            }
        )
    })
}
