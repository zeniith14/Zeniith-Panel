@props(['steps'])
{{-- Dichiara i passi del tour per QUESTA pagina. Uno script inline
     sincrono (non nel bundle Vite, apposta): deve poter girare anche
     prima che Alpine sia pronto, dato che il bottone "Tutorial" in
     topbar legge window.__znTourSteps solo al click, mai prima.
     Ogni voce di $steps: ['selector' => 'CSS selector', 'title' => '...', 'text' => '...']. --}}
<script>window.__znTourSteps = @json($steps);</script>
