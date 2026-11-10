param([string]$Destination = (Join-Path $PSScriptRoot '../../../crystalserver-myacc/templates/tibiacom/images/eclipse'))
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
New-Item -ItemType Directory -Force -Path $Destination | Out-Null
function Export-Cell($Bitmap, $Name, [int]$X, [int]$Y, [int]$Width, [int]$Height) {
    $left = $X + $Width; $top = $Y + $Height; $right = -1; $bottom = -1
    for ($py = $Y; $py -lt ($Y + $Height); $py++) {
        for ($px = $X; $px -lt ($X + $Width); $px++) {
            if ($Bitmap.GetPixel($px, $py).A -gt 32) {
                $left = [Math]::Min($left, $px); $right = [Math]::Max($right, $px)
                $top = [Math]::Min($top, $py); $bottom = [Math]::Max($bottom, $py)
            }
        }
    }
    if ($right -lt $left) { throw "Empty cell: $Name" }
    $rect = [System.Drawing.Rectangle]::new($left, $top, $right-$left+1, $bottom-$top+1)
    $crop = $Bitmap.Clone($rect, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $target = Join-Path $Destination "$Name.png"
    New-Item -ItemType Directory -Force -Path (Split-Path $target) | Out-Null
    $crop.Save($target, [System.Drawing.Imaging.ImageFormat]::Png)
    $crop.Dispose()
    [PSCustomObject]@{file="$Name.png"; x=$left; y=$top; width=$rect.Width; height=$rect.Height}
}
$manifest = @()
$bitmap = [System.Drawing.Bitmap]::new((Join-Path $PSScriptRoot '01-barras-titulos.png'))
try { $manifest += Export-Cell $bitmap 'title-wide' 0 230 1300 180; $manifest += Export-Cell $bitmap 'title-sidebar' 0 710 650 170 } finally { $bitmap.Dispose() }
$bitmap = [System.Drawing.Bitmap]::new((Join-Path $PSScriptRoot '02-botoes.png'))
try {
    $states = @('default','hover','pressed','disabled')
    for ($row=0;$row -lt 4;$row++) {
        $y=[int][Math]::Floor($row*$bitmap.Height/4); $end=[int][Math]::Floor(($row+1)*$bitmap.Height/4)
        $manifest += Export-Cell $bitmap "button-ruby-$($states[$row])" 0 $y 887 ($end-$y)
        $manifest += Export-Cell $bitmap "button-silver-$($states[$row])" 887 $y 887 ($end-$y)
    }
} finally { $bitmap.Dispose() }
$bitmap = [System.Drawing.Bitmap]::new((Join-Path $PSScriptRoot '03-molduras-divisorias.png'))
try {
    $manifest += Export-Cell $bitmap 'frame' 365 0 1045 610
    $manifest += Export-Cell $bitmap 'title-divider' 0 630 1230 105
    $manifest += Export-Cell $bitmap 'article-divider' 0 740 1774 147
} finally { $bitmap.Dispose() }
$names = @('news','account','user-plus','key','book','users','trophy','skull','shield','chart','calendar','history','info','graduation','swords','cart','coins','download','play','chat','camera','globe','chevron-right','chevron-down','chevron-up','close','menu','search','check','warning','logout','gem','lock','tag','potion','settings')
$bitmap = [System.Drawing.Bitmap]::new((Join-Path $PSScriptRoot '04-icones.png'))
try {
    for($row=0;$row -lt 6;$row++) { for($col=0;$col -lt 6;$col++) {
        $x=[int][Math]::Floor($col*$bitmap.Width/6);$y=[int][Math]::Floor($row*$bitmap.Height/6)
        $endX=[int][Math]::Floor(($col+1)*$bitmap.Width/6);$endY=[int][Math]::Floor(($row+1)*$bitmap.Height/6)
        $manifest += Export-Cell $bitmap "icons/$($names[$row*6+$col])" $x $y ($endX-$x) ($endY-$y)
    }}
} finally { $bitmap.Dispose() }
$manifest | ConvertTo-Json | Set-Content -Encoding utf8 (Join-Path $Destination 'slices.json')
Write-Output "Exported $($manifest.Count) lossless PNG crops to $Destination"
