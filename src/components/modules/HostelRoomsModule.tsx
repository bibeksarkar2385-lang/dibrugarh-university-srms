import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchHostels, fetchRooms, useApiCollection } from '../../services/apiBridge';
import { Room, Hostel } from '../../types/srms';
import { Building2, BedDouble, Users, CheckCircle2, AlertTriangle, Layers, Plus, Filter } from 'lucide-react';

export const HostelRoomsModule: React.FC = () => {
  const [selectedHostelId, setSelectedHostelId] = useState<number>(1);
  const hostels = useApiCollection<Hostel>(fetchHostels, () => db.getHostels());
  const rooms = useApiCollection<Room>(fetchRooms, () => db.getRooms());

  const currentHostel = hostels.find((h) => h.hostel_id === selectedHostelId) || hostels[0];
  const hostelRooms = rooms.filter((r) => r.hostel_name?.includes(currentHostel.hostel_code) || r.hostel_name?.includes(currentHostel.hostel_name.split(' ')[0]));

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Hostel, Block & Room Inventory
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables: <code className="text-slate-700">hostels, blocks, floors, rooms, v_room_occupancy</code>
          </p>
        </div>

        <div className="flex items-center gap-2">
          <select
            value={selectedHostelId}
            onChange={(e) => setSelectedHostelId(Number(e.target.value))}
            className="p-2 text-xs font-semibold border border-slate-300 rounded-xl bg-white focus:outline-none focus:border-amber-500"
          >
            {hostels.map((h) => (
              <option key={h.hostel_id} value={h.hostel_id}>
                {h.hostel_name}
              </option>
            ))}
          </select>
        </div>
      </div>

      {/* Selected Hostel Overview Banner */}
      <div className="p-6 rounded-2xl bg-[#101C36] text-white border border-amber-500/20 shadow-lg">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="flex items-center gap-2 text-xs font-mono text-amber-400 font-semibold mb-1">
              <span>{currentHostel.hostel_code}</span>
              <span>·</span>
              <span>{currentHostel.hostel_type === 'BOYS' ? "Boys' Hostel" : "Girls' Hostel"}</span>
            </div>
            <h3 className="text-2xl font-extrabold">{currentHostel.hostel_name}</h3>
            <p className="text-xs text-slate-300 mt-1 max-w-xl">{currentHostel.description}</p>
          </div>

          <div className="grid grid-cols-2 gap-3 text-xs font-mono">
            <div className="p-3 rounded-xl bg-slate-900/80 border border-slate-700 text-center">
              <span className="text-slate-400 block text-[10px]">Total Capacity</span>
              <span className="text-xl font-bold text-white tabular-nums">{currentHostel.total_capacity} Beds</span>
            </div>
            <div className="p-3 rounded-xl bg-slate-900/80 border border-slate-700 text-center">
              <span className="text-slate-400 block text-[10px]">Current Occupancy</span>
              <span className="text-xl font-bold text-amber-400 tabular-nums">{currentHostel.current_occupancy} Beds</span>
            </div>
          </div>
        </div>
      </div>

      {/* Room Matrix Visual Grid */}
      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-6">
          <div className="flex items-center gap-2">
            <Layers className="w-5 h-5 text-amber-600" />
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Floor-wise Room Allocation Matrix
            </h3>
          </div>

          <div className="flex items-center gap-4 text-xs font-mono">
            <span className="flex items-center gap-1.5 text-emerald-700">
              <span className="w-2.5 h-2.5 rounded-full bg-emerald-500" />
              Available
            </span>
            <span className="flex items-center gap-1.5 text-rose-700">
              <span className="w-2.5 h-2.5 rounded-full bg-rose-500" />
              Full
            </span>
            <span className="flex items-center gap-1.5 text-amber-700">
              <span className="w-2.5 h-2.5 rounded-full bg-amber-500" />
              Maintenance
            </span>
          </div>
        </div>

        {/* Room Cards Grid */}
        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
          {rooms.map((room) => {
            const isFull = room.occupied >= room.capacity;
            const avail = room.capacity - room.occupied;
            return (
              <div
                key={room.room_id}
                className={`p-3.5 rounded-xl border transition-all text-xs flex flex-col justify-between ${
                  isFull
                    ? 'bg-rose-50/50 border-rose-200 text-slate-900'
                    : 'bg-emerald-50/50 border-emerald-200 text-slate-900'
                }`}
              >
                <div>
                  <div className="flex items-center justify-between font-mono font-bold">
                    <span className="text-sm">Rm {room.room_number}</span>
                    <span
                      className={`text-[9px] px-1.5 py-0.5 rounded font-bold ${
                        isFull ? 'bg-rose-200 text-rose-800' : 'bg-emerald-200 text-emerald-800'
                      }`}
                    >
                      {room.room_type}
                    </span>
                  </div>
                  <div className="text-[10px] text-slate-500 font-mono mt-0.5">
                    {room.floor_name || 'Ground Floor'}
                  </div>
                </div>

                <div className="mt-3 pt-2 border-t border-slate-200/60 flex items-center justify-between text-[11px] font-mono">
                  <span className="text-slate-500">Beds:</span>
                  <span className="font-bold">
                    {room.occupied}/{room.capacity}
                  </span>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
};
