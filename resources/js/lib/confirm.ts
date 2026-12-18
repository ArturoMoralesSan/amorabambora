import Swal from 'sweetalert2';

export const confirmAction = async (title: string, text: string, confirmButtonText: string): Promise<boolean> =>
    (
        await Swal.fire({
            title,
            text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText,
            cancelButtonText: 'Volver',
            confirmButtonColor: '#2f6670',
            cancelButtonColor: '#6d6473',
        })
    ).isConfirmed;
