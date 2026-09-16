$ErrorActionPreference='Stop'
$root=Split-Path -Parent $PSScriptRoot
$plugin=Join-Path $root 'wordpress/wp-content/plugins/stoqenta'
$marketing=Get-Content -Raw -LiteralPath(Join-Path $plugin 'includes/class-stoqenta-marketing-site.php')
$activator=Get-Content -Raw -LiteralPath(Join-Path $plugin 'includes/class-stoqenta-activator.php')
@('about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','shipping-delivery','account-data')|ForEach-Object{
    if($marketing-notmatch[regex]::Escape("'$_'")){throw "Public content missing: $_"}
    if($activator-notmatch[regex]::Escape("'$_'")){throw "Public page registration missing: $_"}
}
@('Our vision','Our mission','Privacy Policy','Terms and Conditions','Refund and Cancellation Policy','Shipping and Delivery Policy','5–7 working days','Account and Data Information')|ForEach-Object{if($marketing-notmatch[regex]::Escape($_)){throw "Required website content missing: $_"}}
if(-not(Test-Path -LiteralPath(Join-Path $plugin 'assets/content-pages.css'))){throw 'Public content stylesheet missing.'}
Write-Output 'Public website verification passed.'
