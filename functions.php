<?php
function get_photo_info($path) {
    // Lê os dados EXIF da imagem
    $exif = @exif_read_data($path);
    
    if (!$exif) {
        return "Informações técnicas não encontradas.";
    }

    // Extrai o que importa para o estilo "Cyber-Minimalista"
    $camera = $exif['Model'] ?? 'Unknown';
    $fstop = $exif['COMPUTED']['ApertureFNumber'] ?? 'f/0.0';
    $iso = $exif['ISOSpeedRatings'] ?? '0';
    $shutter = $exif['ExposureTime'] ?? '0';

    return [
        'camera' => $camera,
        'aperture' => $fstop,
        'iso' => "ISO $iso",
        'shutter' => "$shutter s"
    ];
}
?>