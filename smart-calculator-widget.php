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

        /* Energy Flow Breakdown Visuals */
        .ef-container { margin-top: 30px; background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border: 1px solid #e2e8f0; }
        .ef-title { font-size: 1.2rem; font-weight: 700; color: #0f172a; margin-bottom: 20px; text-align: center; }
        
        .ef-bar-wrapper { width: 100%; height: 36px; background: #e2e8f0; border-radius: 18px; overflow: hidden; display: flex; box-shadow: inset 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 25px; }
        .ef-segment { height: 100%; display: flex; align-items: center; justify-content: center; color: white; font-size: 0.8rem; font-weight: 600; transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1); overflow: hidden; white-space: nowrap; }
        
        .c-home { background: #3b82f6; }
        .c-batt { background: #10b981; }
        .c-water { background: #f59e0b; }
        .c-ev { background: #8b5cf6; }
        .c-grid { background: #64748b; }
        .c-thermo { background: #ef4444; }

        .ef-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 15px; }
        .ef-card { background: #f8fafc; border-radius: 8px; padding: 15px; text-align: center; border: 1px solid #e2e8f0; transition: transform 0.2s; }
        .ef-card:hover { transform: translateY(-3px); box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        .ef-card-icon { width: 36px; height: 36px; margin: 0 auto 10px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 1.1rem; }
        .ef-card-title { font-size: 0.8rem; font-weight: 600; color: #64748b; text-transform: uppercase; margin-bottom: 5px; }
        .ef-card-val { font-size: 1.2rem; font-weight: 700; color: #0f172a; }

        /* Dropdown UI Upgrade */
        .calc-select { 
            width: 100%; 
            padding: 14px 20px; 
            border: 2px solid #e2e8f0; 
            border-radius: 10px; 
            font-size: 1rem; 
            color: #334155; 
            background: #ffffff; 
            cursor: pointer; 
            outline: none; 
            appearance: none; 
            -webkit-appearance: none;
            transition: all 0.3s ease;
            box-shadow: 0 2px 5px rgba(0,0,0,0.02);
            font-weight: 500;
        }
        .calc-select:hover { border-color: #cbd5e1; box-shadow: 0 4px 8px rgba(0,0,0,0.04); }
        .calc-select:focus { border-color: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15); }
        
        .calc-select-wrapper { position: relative; width: 100%; }
        .calc-select-wrapper::after { 
            content: '\f078'; /* FontAwesome chevron-down */
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute; 
            right: 18px; 
            top: 50%; 
            transform: translateY(-50%); 
            font-size: 0.9rem; 
            color: #10b981; 
            pointer-events: none; 
            transition: transform 0.3s ease;
        }
        .calc-select:focus + .calc-select-wrapper::after { transform: translateY(-50%) rotate(180deg); }

        /* Icon styling for section titles */
        .sec-icon { color: #10b981; margin-right: 8px; font-size: 1.1rem; }
        .sec-icon.blue { color: #3b82f6; }
        .sec-icon.orange { color: #f59e0b; }
        .sec-icon.purple { color: #8b5cf6; }

        /* Results Cards */
        .results-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-top: 40px; margin-bottom: 30px; }
        @media (max-width: 900px) { .results-grid { grid-template-columns: 1fr 1fr; } }
        .result-card { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 20px 15px; border-radius: 8px; text-align: left; transition: transform 0.2s; }
        .result-card:hover { transform: translateY(-3px); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.1); }
        .rc-title { font-size: 0.85rem; color: #047857; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px; margin-bottom: 8px; }
        .rc-value { font-size: 1.8rem; font-weight: 700; color: #15803d; margin-bottom: 5px; }
        .rc-value.orange { color: #ea580c; }
        .rc-sub { font-size: 0.8rem; color: #64748b; }
    </style>

    <div class="text-center" style="margin-bottom: 40px;">
        <h2 style="font-size: 2.2rem; font-weight: 700; color: #0f172a; margin-bottom: 10px;">Smart Energy Flow Calculator</h2>
        <p style="color: #64748b; font-size: 1.1rem; max-width: 700px; margin: 0 auto;">See exactly where every kilowatt goes. The most detailed and transparent solar calculator in Ireland.</p>
    </div>

    <div class="calc-grid" style="align-items: end;">
        <!-- Left Column -->
        <div style="background: #ffffff; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 15px rgba(0,0,0,0.02);">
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
            <div class="calc-section-title"><i class="fa-solid fa-compass sec-icon"></i> Roof orientation</div>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-ori">
                    <option value="1.0">South</option>
                    <option value="0.95">SE / SW</option>
                    <option value="0.85">East / West</option>
                    <option value="0.70">North</option>
                </select>
            </div>
        </div>

        <!-- Left Col 2 -->
        <div>
            <div class="calc-section-title"><i class="fa-solid fa-house-user sec-icon blue"></i> Daytime electricity use</div>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-use">
                    <option value="1500">Mostly home during day</option>
                    <option value="1000" selected>Some daytime use</option>
                    <option value="500">Out all day</option>
                </select>
            </div>
        </div>

        <!-- Right Col 2 -->
        <div>
            <div class="calc-section-title"><i class="fa-solid fa-car-battery sec-icon"></i> Battery storage</div>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-bat">
                    <option value="0" data-kwh="0">No battery</option>
                    <option value="3000" data-kwh="1250">5 kWh battery (+€3,000)</option>
                    <option value="4500" data-kwh="2500">10 kWh battery (+€4,500)</option>
                </select>
            </div>
        </div>

        <!-- Left Col 3: Diverter -->
        <div>
            <div class="calc-section-title"><i class="fa-solid fa-shower sec-icon orange"></i> Hot water diverter (from PV)</div>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-diverter">
                    <option value="0" data-kwh="0">No diverter</option>
                    <option value="450" data-kwh="1200">Add Myenergi Eddi (+€450)</option>
                </select>
            </div>
        </div>

        <!-- Right Col 3: EV Charger -->
        <div>
            <div class="calc-section-title"><i class="fa-solid fa-car sec-icon purple"></i> Smart EV charger</div>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-ev">
                    <option value="0" data-kwh="0">No charger</option>
                    <option value="1200" data-kwh="2000">Add Myenergi Zappi (+€1,200)</option>
                </select>
            </div>
        </div>

        <!-- Left Col 4: Thermodynamic -->
        <div style="grid-column: 1 / -1; margin-top: 10px; background: #fff5f5; border: 1px solid #fecaca; padding: 25px; border-radius: 12px;">
            <div class="calc-section-title"><i class="fa-solid fa-temperature-arrow-up" style="color: #ef4444;"></i> Independent Thermodynamic System</div>
            <p style="font-size:0.85rem; color:#64748b; margin-bottom:12px;">Heats water 365 days a year day & night (Independent of PV)</p>
            <div class="calc-select-wrapper">
                <select class="calc-select" id="sel-thermo" style="border-color: #fecaca;">
                    <option value="0" data-sav="0">No Thermodynamic System</option>
                    <option value="5000" data-sav="600">Add Eco Unit / Solar Box (+€5,000)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Energy Flow Breakdown Visual -->
    <div class="ef-container">
        <div class="ef-title">How Your Solar Energy Is Distributed Annually</div>
        
        <div class="ef-bar-wrapper">
            <div class="ef-segment c-home" id="bar-home" style="width: 30%;" title="Direct Home Usage"></div>
            <div class="ef-segment c-batt" id="bar-batt" style="width: 20%;" title="Battery Storage"></div>
            <div class="ef-segment c-water" id="bar-water" style="width: 10%;" title="Hot Water Diverter"></div>
            <div class="ef-segment c-ev" id="bar-ev" style="width: 10%;" title="EV Charging"></div>
            <div class="ef-segment c-grid" id="bar-grid" style="width: 30%;" title="Grid Export"></div>
        </div>

        <div class="ef-cards">
            <!-- Home -->
            <div class="ef-card">
                <div class="ef-card-icon c-home"><i class="fa-solid fa-house"></i></div>
                <div class="ef-card-title">Home Use</div>
                <div class="ef-card-val" id="val-home">0 kWh</div>
            </div>
            <!-- Battery -->
            <div class="ef-card" id="card-batt" style="opacity: 0.5;">
                <div class="ef-card-icon c-batt"><i class="fa-solid fa-car-battery"></i></div>
                <div class="ef-card-title">Battery</div>
                <div class="ef-card-val" id="val-batt">0 kWh</div>
            </div>
            <!-- Hot Water -->
            <div class="ef-card" id="card-water" style="opacity: 0.5;">
                <div class="ef-card-icon c-water"><i class="fa-solid fa-shower"></i></div>
                <div class="ef-card-title">Hot Water</div>
                <div class="ef-card-val" id="val-water">0 kWh</div>
            </div>
            <!-- EV -->
            <div class="ef-card" id="card-ev" style="opacity: 0.5;">
                <div class="ef-card-icon c-ev"><i class="fa-solid fa-car"></i></div>
                <div class="ef-card-title">EV Charging</div>
                <div class="ef-card-val" id="val-ev">0 kWh</div>
            </div>
            <!-- Grid Export -->
            <div class="ef-card">
                <div class="ef-card-icon c-grid"><i class="fa-solid fa-tower-cell"></i></div>
                <div class="ef-card-title">Grid Export</div>
                <div class="ef-card-val" id="val-grid">0 kWh</div>
            </div>
        </div>
    </div>

    <!-- Result Cards -->
    <div class="results-grid">
        <div class="result-card">
            <div class="rc-title">SEAI GRANT</div>
            <div class="rc-value" id="res-grant">€1,800</div>
            <div class="rc-sub" id="res-grant-sub-smart">Capped at 4 kWp</div>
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

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const sysSlider = document.getElementById('sys-size');
            const kwpVal = document.getElementById('kwp-val');
            const panelVal = document.getElementById('panel-val');
            
            // Dropdowns
            const selOri = document.getElementById('sel-ori');
            const selUse = document.getElementById('sel-use');
            const selBat = document.getElementById('sel-bat');
            const selDiverter = document.getElementById('sel-diverter');
            const selEv = document.getElementById('sel-ev');
            const selThermo = document.getElementById('sel-thermo');
            
            let currentConfig = {
                kwp: 4.4,
                ori: 1.0,
                homeBaseUse: 1000,
                batCost: 0,
                batCap: 0,
                diverterCost: 0,
                diverterCap: 0,
                evCost: 0,
                evCap: 0,
                thermoCost: 0,
                thermoSav: 0,
                exportRate: 0.195,
                importRate: 0.35
            };

            function readDropdowns() {
                currentConfig.ori = parseFloat(selOri.value);
                currentConfig.homeBaseUse = parseFloat(selUse.value);
                
                const optBat = selBat.options[selBat.selectedIndex];
                currentConfig.batCost = parseFloat(optBat.value);
                currentConfig.batCap = parseFloat(optBat.getAttribute('data-kwh'));

                const optDiv = selDiverter.options[selDiverter.selectedIndex];
                currentConfig.diverterCost = parseFloat(optDiv.value);
                currentConfig.diverterCap = parseFloat(optDiv.getAttribute('data-kwh'));

                const optEv = selEv.options[selEv.selectedIndex];
                currentConfig.evCost = parseFloat(optEv.value);
                currentConfig.evCap = parseFloat(optEv.getAttribute('data-kwh'));

                const optThermo = selThermo.options[selThermo.selectedIndex];
                currentConfig.thermoCost = parseFloat(optThermo.value);
                currentConfig.thermoSav = parseFloat(optThermo.getAttribute('data-sav'));
            }

            // UI Interactions
            sysSlider.addEventListener('input', function() {
                currentConfig.kwp = parseFloat(this.value);
                updateDisplay();
                calculateFlow();
            });

            [selOri, selUse, selBat, selDiverter, selEv, selThermo].forEach(select => {
                select.addEventListener('change', function() {
                    readDropdowns();
                    calculateFlow();
                });
            });

            function animateNum(id, endValue, prefix = "", suffix = "", isInt = true) {
                const obj = document.getElementById(id);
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

            function calculateFlow() {
                // Total PV Generation (Avg 900 kWh per kWp in Ireland, adjusted for orientation)
                let totalGeneration = currentConfig.kwp * 900 * currentConfig.ori;
                let remainingGen = totalGeneration;

                // 1. Direct Home Use (Capped by actual base use, or 45% of total generation max)
                let homeUseLimit = Math.min(currentConfig.homeBaseUse, totalGeneration * 0.45);
                let homeUse = Math.min(remainingGen, homeUseLimit);
                remainingGen -= homeUse;

                // 2. Battery Storage
                let batUse = Math.min(remainingGen, currentConfig.batCap);
                remainingGen -= batUse;
                document.getElementById('card-batt').style.opacity = currentConfig.batCap > 0 ? '1' : '0.5';

                // 3. Hot Water Diverter
                let waterUse = Math.min(remainingGen, currentConfig.diverterCap);
                remainingGen -= waterUse;
                document.getElementById('card-water').style.opacity = currentConfig.diverterCap > 0 ? '1' : '0.5';

                // 4. EV Charger
                let evUse = Math.min(remainingGen, currentConfig.evCap);
                remainingGen -= evUse;
                document.getElementById('card-ev').style.opacity = currentConfig.evCap > 0 ? '1' : '0.5';

                // 5. Grid Export
                let gridUse = remainingGen; // Whatever is left

                // Update UI Visuals (Progress Bar)
                document.getElementById('bar-home').style.width = ((homeUse / totalGeneration) * 100) + '%';
                document.getElementById('bar-batt').style.width = ((batUse / totalGeneration) * 100) + '%';
                document.getElementById('bar-water').style.width = ((waterUse / totalGeneration) * 100) + '%';
                document.getElementById('bar-ev').style.width = ((evUse / totalGeneration) * 100) + '%';
                document.getElementById('bar-grid').style.width = ((gridUse / totalGeneration) * 100) + '%';

                // Hide empty segments for better visual
                document.getElementById('bar-batt').style.display = batUse > 0 ? 'flex' : 'none';
                document.getElementById('bar-water').style.display = waterUse > 0 ? 'flex' : 'none';
                document.getElementById('bar-ev').style.display = evUse > 0 ? 'flex' : 'none';
                document.getElementById('bar-grid').style.display = gridUse > 0 ? 'flex' : 'none';

                // Update kWh Text
                animateNum('val-home', homeUse, "", " kWh");
                animateNum('val-batt', batUse, "", " kWh");
                animateNum('val-water', waterUse, "", " kWh");
                animateNum('val-ev', evUse, "", " kWh");
                animateNum('val-grid', gridUse, "", " kWh");

                // ================= FINANCIALS =================

                // Base System Cost
                const baseLvpCost = 2000 + (currentConfig.kwp * 1250);
                const grossCost = baseLvpCost + currentConfig.batCost + currentConfig.diverterCost + currentConfig.evCost + currentConfig.thermoCost;

                // Grant Logic (SEAI: €700/kWp first 2kWp, €200/kWp next 2kWp, max €1,800 + €600 Battery Grant for 5kWh+)
                let pvGrant = 0;
                if (currentConfig.kwp <= 2) {
                    pvGrant = currentConfig.kwp * 700;
                } else if (currentConfig.kwp <= 4) {
                    pvGrant = (2 * 700) + ((currentConfig.kwp - 2) * 200);
                } else {
                    pvGrant = 1800;
                }
                
                const batGrant = (currentConfig.batCost > 0 || currentConfig.batCap >= 1000) ? 600 : 0;
                const grant = pvGrant + batGrant;
                
                const netCost = grossCost - grant;

                // Savings
                // Self Consumed = Home + Battery + Water + EV
                const totalSelfConsumed = homeUse + batUse + waterUse + evUse;
                const billSavings = totalSelfConsumed * currentConfig.importRate;
                const exportIncome = gridUse * currentConfig.exportRate;
                
                // Total Annual Savings
                const annualSavings = billSavings + exportIncome + currentConfig.thermoSav;
                
                const payback = netCost / annualSavings;

                // Update Result Cards
                animateNum('res-grant', grant, "€");
                const grantSubEl = document.getElementById('res-grant-sub-smart');
                if (grantSubEl) {
                    grantSubEl.innerText = (batGrant > 0) ? "PV + €600 Battery (Max €2,400)" : "Capped at 4 kWp (Max €1,800)";
                }
                animateNum('res-net', netCost, "€");
                animateNum('res-gross', grossCost, "Before grant: €");
                animateNum('res-sav', annualSavings, "€");
                animateNum('res-payback', payback, "", " yrs", false);
            }

            // Init
            updateDisplay();
            calculateFlow();
        });
    </script>
</div>
