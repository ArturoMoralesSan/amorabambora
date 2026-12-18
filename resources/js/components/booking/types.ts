export type Category = 'hotel' | 'grooming' | 'daycare';

export type BookingService = {
    id: number;
    category: Category;
    name: string;
    description: string | null;
    sessions: number;
    prices: { size: string; long_hair: boolean; price: number }[];
};

export type BookingOptions = {
    services: BookingService[];
    products: { id: number; category: string; name: string; price: number; image: string | null }[];
    categories: Record<string, string>;
    sizes: Record<string, string>;
    maxDate: string;
    holdMinutes: number;
    checkin: string;
    checkout: string;
};

export type Slot = { date: string; time: string | null };

export type BookingItem = {
    key: number;
    category: Category;
    service_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    arrival_time: string | null;
    slots: Slot[];
};

export type BookingPet = { key: number; name: string; breed: string; size: string; long_hair: boolean; notes: string; items: BookingItem[] };

export type Quote = {
    lines: { description: string; pet_name?: string; quantity: number; discount: number; offer_name: string | null; total: number; category: string; service_id: number | null }[];
    subtotal: number;
    discount: number;
    coupon: string | null;
    coupon_discount: number;
    total: number;
};

export type DayStatus = 'free' | 'full' | 'closed';
export type DayInfo = { status: DayStatus; hours?: Record<string, boolean> };
