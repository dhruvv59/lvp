                <div class="advanced-roi-calculator-container" style="max-width: 1100px; margin: 60px auto 0; padding: 40px; background: #f8fafc; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.08); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;">
                    
                    <style>
                        .calc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 30px; }
                        @media (max-width: 768px) { .calc-grid { grid-template-columns: 1fr; gap: 20px; } }
                        
                        .calc-section-title { font-size: 1rem; font-weight: 600; color: #1e293b; margin-bottom: 12px; }
                        
                        /* Range Slider */
                        .slider-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 15px; }
                        .slider-value-main { font-size: 1.75rem; font-weight: 700; color: #0f172a; }
                        .slider-panels { font-size: 0.95rem; color: #10b981; font-weight: 600; }
                        
                        input[type=range] { -webkit-appearance: none; width: 100%; background: transparent; margin: 10px 0; }
                        input[type=range]:focus { outline: none; }
                        input[type=range]::-webkit-slider-runnable-track { width: 100%; height: 8px; cursor: pointer; background: #e2e8f0; border-radius: 4px; }
                        input[type=range]::-webkit-slider-thumb { height: 24px; width: 24px; border-radius: 50%; background: #10b981; cursor: pointer; -webkit-appearance: none; margin-top: -8px; box-shadow: 0 2px 5px rgba(0,0,0,0.2); }
                        .slider-labels { display: flex; justify-content: space-between; font-size: 0.8rem; color: #64748b; margin-top: 5px; }

                        /* Button Groups */
                        .btn-group-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
                        .btn-group-col { display: flex; flex-direction: column; gap: 10px; }
                        .calc-btn { background: #fff; border: 1px solid #cbd5e1; color: #475569; padding: 10px 15px; border-radius: 6px; font-size: 0.95rem; cursor: pointer; transition: all 0.2s; text-align: left; }
                        .calc-btn:hover { border-color: #94a3b8; }
                        .calc-btn.active { background: #10b981; color: #fff; border-color: #10b981; font-weight: 600; box-shadow: 0 4px 6px rgba(16, 185, 129, 0.25); }

                        /* Dropdown */
                        .calc-select { width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; color: #1e293b; background: #fff; cursor: pointer; outline: none; appearance: none; }
                        .calc-select-wrapper { position: relative; }
                        .calc-select-wrapper::after { content: '\25BC'; position: absolute; right: 15px; top: 50%; transform: translateY(-50%); font-size: 0.8rem; color: #10b981; pointer-events: none; }

                        /* Results Cards */
                        .results-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-top: 40px; margin-bottom: 30px; }
                        @media (max-width: 900px) { .results-grid { grid-template-columns: 1fr 1fr; } }
                        .result-card { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 20px 15px; border-radius: 8px; text-align: left; transition: transform 0.2s; }
                        .result-card:hover { transform: translateY(-3px); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.1); }
                        .rc-title { font-size: 0.85rem; color: #047857; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px; margin-bottom: 8px; }
                        .rc-value { font-size: 1.8rem; font-weight: 700; color: #15803d; margin-bottom: 5px; }
                        .rc-value.orange { color: #ea580c; }
                        .rc-sub { font-size: 0.8rem; color: #64748b; }

                        /* Table */
                        .calc-table-title { font-size: 1.1rem; font-weight: 600; color: #1e293b; margin-bottom: 15px; margin-top: 20px;}
                        .calc-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.04); }
                        .calc-table tr { border-bottom: 1px solid #f1f5f9; }
                        .calc-table tr:last-child { border-bottom: none; }
                        .calc-table td { padding: 15px; font-size: 0.95rem; color: #475569; }
                        .calc-table td:nth-child(2) { text-align: right; font-weight: 600; color: #0f172a; }
                        .calc-table tr.highlight-row { background: #f8fafc; }
                    </style>

                    <div class="calc-grid">
                        <!-- Left Column -->
                        <div>
                            <div class="slider-header">
                                <span class="slider-value-main" id="kwp-val">4.4 kWp</span>
                                <span class="slider-panels" id="panel-val">10 panels</span>
                            </div>
                            <input type="range" id="sys-size" min="2" max="8" step="0.1" value="4.4">
                            <div class="slider-labels">
                                <span>2 kWp</span>
                                <span>5 kWp</span>
                                <span>8 kWp</span>
                            </div>
                        </div>

                        <!-- Right Column -->
                        <div>
                            <div class="calc-section-title">Roof orientation</div>
                            <div class="btn-group-grid">
                                <button class="calc-btn active" data-group="ori" data-val="1.0">South</button>
                                <button class="calc-btn" data-group="ori" data-val="0.95">SE / SW</button>
                                <button class="calc-btn" data-group="ori" data-val="0.85">East / West</button>
                                <button class="calc-btn" data-group="ori" data-val="0.70">North</button>
                            </div>
                        </div>

                        <!-- Left Col 2 -->
                        <div>
                            <div class="calc-section-title">Daytime electricity use</div>
                            <div class="btn-group-col">
                                <button class="calc-btn" data-group="use" data-val="0.4">Mostly home during day</button>
                                <button class="calc-btn active" data-group="use" data-val="0.3">Some daytime use</button>
                                <button class="calc-btn" data-group="use" data-val="0.2">Out all day</button>
                            </div>
                        </div>

                        <!-- Right Col 2 -->
                        <div>
                            <div class="calc-section-title">Battery storage</div>
                            <div class="btn-group-col">
                                <button class="calc-btn active" data-group="bat" data-val="0">No battery</button>
                                <button class="calc-btn" data-group="bat" data-val="3000" data-boost="0.3">5 kWh battery (+€3,000)</button>
                                <button class="calc-btn" data-group="bat" data-val="4500" data-boost="0.4">10 kWh battery (+€4,500)</button>
                            </div>
                        </div>

                        <!-- Left Col 3: Diverter -->
                        <div>
                            <div class="calc-section-title">Hot water diverter</div>
                            <div class="btn-group-col">
                                <button class="calc-btn active" data-group="diverter" data-val="0">No diverter</button>
                                <button class="calc-btn" data-group="diverter" data-val="450">Add Myenergi Eddi (+€450)</button>
                            </div>
                        </div>

                        <!-- Right Col 3: EV Charger -->
                        <div>
                            <div class="calc-section-title">Smart EV charger</div>
                            <div class="btn-group-col">
                                <button class="calc-btn active" data-group="ev" data-val="0">No charger</button>
                                <button class="calc-btn" data-group="ev" data-val="1200">Add Myenergi Zappi (+€1,200)</button>
                            </div>
                        </div>
                    </div>

                    <!-- Result Cards -->
                    <div class="results-grid">
                        <div class="result-card">
                            <div class="rc-title">SEAI GRANT</div>
                            <div class="rc-value" id="res-grant">€1,800</div>
                            <div class="rc-sub" id="res-grant-sub">Capped at 4 kWp</div>
                        </div>
                        <div class="result-card">
                            <div class="rc-title">NET COST</div>
                            <div class="rc-value" id="res-net">€6,420</div>
                            <div class="rc-sub" id="res-gross">Before grant: €8,220</div>
                        </div>
                        <div class="result-card">
                            <div class="rc-title">ANNUAL SAVINGS</div>
                            <div class="rc-value orange" id="res-sav">€905</div>
                            <div class="rc-sub">Bill savings + export</div>
                        </div>
                        <div class="result-card">
                            <div class="rc-title">PAYBACK</div>
                            <div class="rc-value" id="res-payback">7.1 yrs</div>
                            <div class="rc-sub">Then 18+ yrs free</div>
                        </div>
                    </div>

                    <div class="calc-table-title">Detailed breakdown</div>
                    <table class="calc-table">
                        <tr>
                            <td>Annual electricity generated</td>
                            <td id="dt-gen">3,890 kWh</td>
                        </tr>
                        <tr>
                            <td>Self-consumed by your home</td>
                            <td id="dt-self">35% (1,361 kWh)</td>
                        </tr>
                        <tr>
                            <td>Exported to grid</td>
                            <td id="dt-exp">2,528 kWh</td>
                        </tr>
                        <tr class="highlight-row">
                            <td>Annual electricity bill savings (Assumed 35c/kWh import)</td>
                            <td id="dt-bill-sav">€476</td>
                        </tr>
                        <tr class="highlight-row">
                            <td>Annual export income</td>
                            <td id="dt-exp-inc">€493</td>
                        </tr>
                        <tr>
                            <td style="color:#10b981; font-weight:600;">Total estimated 25-year savings</td>
                            <td id="dt-25y" style="color:#10b981; font-size: 1.1rem;">€22,625</td>
                        </tr>
                    </table>

                </div>

                <script>
                    document.addEventListener("DOMContentLoaded", function() {
                        const sysSlider = document.getElementById('sys-size');
                        const kwpVal = document.getElementById('kwp-val');
                        const panelVal = document.getElementById('panel-val');
                        const buttons = document.querySelectorAll('.calc-btn');
                        
                        let currentConfig = {
                            kwp: 4.4,
                            ori: 1.0,
                            useBase: 0.3,
                            batCost: 0,
                            batBoost: 0,
                            diverterCost: 0,
                            evCost: 0,
                            exportRate: 0.195 // Default export rate used when dropdown is removed
                        };

                        // UI Interactions
                        sysSlider.addEventListener('input', function() {
                            currentConfig.kwp = parseFloat(this.value);
                            updateDisplay();
                            calculate();
                        });

                        buttons.forEach(btn => {
                            btn.addEventListener('click', function() {
                                const group = this.getAttribute('data-group');
                                // Remove active from siblings
                                document.querySelectorAll(`.calc-btn[data-group="${group}"]`).forEach(b => b.classList.remove('active'));
                                this.classList.add('active');

                                const val = parseFloat(this.getAttribute('data-val'));
                                if (group === 'ori') currentConfig.ori = val;
                                if (group === 'use') currentConfig.useBase = val;
                                if (group === 'bat') {
                                    currentConfig.batCost = val;
                                    currentConfig.batBoost = parseFloat(this.getAttribute('data-boost') || 0);
                                }
                                if (group === 'diverter') currentConfig.diverterCost = val;
                                if (group === 'ev') currentConfig.evCost = val;
                                calculate();
                            });
                        });

                        function animateNum(id, endValue, prefix = "", suffix = "", isInt = true) {
                            const obj = document.getElementById(id);
                            // Skip animation for immediate responsiveness to slider, just update text
                            if (isInt) {
                                obj.innerText = prefix + Math.round(endValue).toLocaleString() + suffix;
                            } else {
                                obj.innerText = prefix + endValue.toFixed(1) + suffix;
                            }
                        }

                        function updateDisplay() {
                            kwpVal.innerText = currentConfig.kwp.toFixed(1) + " kWp";
                            const panels = Math.round(currentConfig.kwp / 0.44);
                            panelVal.innerText = panels + " panels";
                        }

                        function calculate() {
                            // 1. Costs
                            // Updated to perfectly map to LVP text ranges: 2kW=€4.5k, 4kW=€7k, 8kW=€12k
                            const baseLvpCost = 2000 + (currentConfig.kwp * 1250);
                            const grossCost = baseLvpCost + currentConfig.batCost + currentConfig.diverterCost + currentConfig.evCost;
                            
                            // 2. Grant (SEAI: €700/kWp first 2kWp, €200/kWp next 2kWp, max €1,800 + €600 Battery Grant for 5kWh+)
                            let pvGrant = 0;
                            if (currentConfig.kwp <= 2) {
                                pvGrant = currentConfig.kwp * 700;
                            } else if (currentConfig.kwp <= 4) {
                                pvGrant = (2 * 700) + ((currentConfig.kwp - 2) * 200);
                            } else {
                                pvGrant = 1800;
                            }
                            
                            const batGrant = (currentConfig.batCost > 0) ? 600 : 0;
                            const grant = pvGrant + batGrant;
                            
                            const netCost = grossCost - grant;

                            // 3. Energy Generation (Irish average ~900 kWh per kWp South)
                            const generation = currentConfig.kwp * 900 * currentConfig.ori;

                            // 4. Self Consumption
                            let selfConsPercent = currentConfig.useBase + currentConfig.batBoost;
                            if (selfConsPercent > 0.95) selfConsPercent = 0.95; // Max 95% cap
                            
                            const selfConsKwh = generation * selfConsPercent;
                            const exportKwh = generation - selfConsKwh;

                            // 5. Financials
                            const importRate = 0.35; // Assumed 35c/kWh
                            const billSavings = selfConsKwh * importRate;
                            const exportIncome = exportKwh * currentConfig.exportRate;
                            const annualSavings = billSavings + exportIncome;
                            
                            const payback = netCost / annualSavings;
                            const total25y = (annualSavings * 25);

                            // Update UI Cards
                            animateNum('res-grant', grant, "€");
                            const grantSubEl = document.getElementById('res-grant-sub');
                            if (grantSubEl) {
                                grantSubEl.innerText = (batGrant > 0) ? "PV + €600 Battery (Max €2,400)" : "Capped at 4 kWp (Max €1,800)";
                            }
                            animateNum('res-net', netCost, "€");
                            animateNum('res-gross', grossCost, "Before grant: €");
                            animateNum('res-sav', annualSavings, "€");
                            animateNum('res-payback', payback, "", " yrs", false);

                            // Update Table
                            animateNum('dt-gen', generation, "", " kWh");
                            
                            const pctStr = Math.round(selfConsPercent * 100) + "% (";
                            const dtSelfEl = document.getElementById('dt-self');
                            dtSelfEl.innerText = pctStr + Math.round(selfConsKwh).toLocaleString() + " kWh)";

                            animateNum('dt-exp', exportKwh, "", " kWh");
                            animateNum('dt-bill-sav', billSavings, "€");
                            animateNum('dt-exp-inc', exportIncome, "€");
                            animateNum('dt-25y', total25y, "€");
                        }

                        // Init
                        updateDisplay();
                        calculate();
                    });
                </script>
            </div>
